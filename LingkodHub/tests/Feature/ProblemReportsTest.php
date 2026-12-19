<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingDispute;
use App\Models\BookingImage;
use App\Models\ProviderProfile;
use App\Models\ProviderService;
use App\Models\Refund;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AddsWorkPhotos;
use Tests\TestCase;

/**
 * Problem reports with photos, the provider's one answer, and reports made within 7 days after a job was completed
 * (the job stays completed; the admin closes the report or sends an amount back from the provider's share).
 */
class ProblemReportsTest extends TestCase
{
    use AddsWorkPhotos;
    use RefreshDatabase;

    private ProviderService $windowCleaning;

    /** @var array<int, string> report and answer photos written to the private disk */
    private array $reportPhotoPaths = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // resident Juan Dela Cruz, provider Santos Home Services (Window Cleaning 370)
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));

        $this->windowCleaning = ProviderProfile::firstWhere('business_name', 'Santos Home Services')->providerServices()
            ->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))->firstOrFail();

        $this->as('admin@demo.com')->putJson('/api/admin/settings/payments', [
            'platform_fee' => 30, 'gcash_account_name' => 'LingkodHub Davao', 'gcash_number' => '09171234567',
        ])->assertOk();

        // The test database is rolled back before the app is destroyed, so paths are collected as photos are added.
        $this->beforeApplicationDestroyed(fn () => Storage::disk('local')->delete($this->reportPhotoPaths));
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    /** A Window Cleaning booking (₱370 + ₱30 fee = ₱400), paid by GCash and verified, marked done by the provider. */
    private function markedDone(string $time = '10:00'): Booking
    {
        $id = $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $this->windowCleaning->id,
            'booking_date' => '2026-12-14',
            'booking_time' => $time,
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Six windows, ground floor and upstairs.',
            'payment_method' => 'gcash',
        ])->assertCreated()->json('data.id');
        $booking = Booking::findOrFail($id);

        $this->provider($booking, 'accept')->assertOk();
        $this->as('resident@demo.com')->postJson("/api/bookings/{$id}/payment", ['reference_number' => "GC{$id}0001"])->assertOk();
        $this->as('admin@demo.com')->postJson("/api/admin/payments/{$booking->payment->id}/verify")->assertOk();
        $this->provider($booking, 'start')->assertOk();
        $this->addAfterPhoto($id);
        $this->provider($booking, 'complete')->assertOk();

        return $booking->refresh();
    }

    private function completed(string $time = '10:00'): Booking
    {
        $booking = $this->markedDone($time);
        $this->as('resident@demo.com')->postJson("/api/bookings/{$booking->id}/confirm")->assertOk();

        return $booking->refresh();
    }

    private function provider(Booking $booking, string $action, array $data = [])
    {
        return $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$booking->id}/{$action}", $data);
    }

    /** Multipart request, so photos can be attached. */
    private function upload(string $email, string $url, array $data)
    {
        $this->as($email);
        $response = $this->post($url, $data, ['Accept' => 'application/json']);
        $this->reportPhotoPaths = array_values(array_unique([...$this->reportPhotoPaths, ...BookingImage::query()
            ->whereIn('stage', [BookingImage::STAGE_PROBLEM, BookingImage::STAGE_ANSWER])->get()
            ->map(fn (BookingImage $image) => $image->getRawOriginal('image_path'))->all()]));

        return $response;
    }

    private function report(Booking $booking, int $photos = 0, array $data = [])
    {
        return $this->upload('resident@demo.com', "/api/bookings/{$booking->id}/report-problem", $data + [
            'reason' => 'returned',
            'details' => 'Two windows upstairs still have streaks.',
            'images' => $photos ? array_map(fn ($i) => UploadedFile::fake()->image("problem{$i}.jpg"), range(1, $photos)) : [],
        ]);
    }

    private function answer(Booking $booking, string $text, int $photos = 0, string $email = 'provider@demo.com')
    {
        return $this->upload($email, "/api/provider/bookings/{$booking->id}/report-answer", [
            'answer' => $text,
            'images' => $photos ? array_map(fn ($i) => UploadedFile::fake()->image("answer{$i}.jpg"), range(1, $photos)) : [],
        ]);
    }

    private function resolve(Booking $booking, array $data)
    {
        return $this->as('admin@demo.com')->postJson("/api/admin/disputes/{$booking->refresh()->dispute->id}/resolve", $data);
    }

    private function kinds(string $email): array
    {
        return User::firstWhere('email', $email)->notifications()->get()->pluck('data.kind')->all();
    }

    private function balance(): array
    {
        return $this->as('provider@demo.com')->getJson('/api/provider/earnings')->assertOk()->json('data.balance');
    }

    public function test_report_with_photos_before_confirming(): void
    {
        $booking = $this->markedDone();

        $this->report($booking, photos: 2)->assertOk()
            ->assertJsonPath('data.status', 'disputed')
            ->assertJsonPath('data.dispute.reasonLabel', 'The problem came back')
            ->assertJsonPath('data.dispute.afterCompletion', false)
            ->assertJsonCount(2, 'data.dispute.photos')
            ->assertJsonPath('data.dispute.answer', null)
            ->assertJsonPath('data.dispute.answerBy', now()->addHours(48)->toIso8601String())
            ->assertJsonPath('message', 'Problem reported. LingkodHub will look into it and get back to you.');

        $photo = $booking->refresh()->images()->where('stage', 'problem')->first();
        $this->assertTrue(Storage::disk('local')->exists($photo->getRawOriginal('image_path')));

        // The provider sees them, can't delete them, and can answer.
        $detail = $this->as('provider@demo.com')->getJson("/api/provider/bookings/{$booking->id}")
            ->assertJsonCount(2, 'data.dispute.photos')
            ->assertJsonPath('data.can.answerReport', true);
        $this->assertFalse(collect($detail->json('data.images'))->firstWhere('stage', 'problem')['canDelete']);
        $this->as('provider@demo.com')->deleteJson("/api/provider/bookings/{$booking->id}/photos/{$photo->id}")->assertNotFound();

        $this->assertContains('booking.disputed', $this->kinds('provider@demo.com'));
        $this->assertStringContainsString('within 48 hours', User::firstWhere('email', 'provider@demo.com')->notifications()
            ->get()->firstWhere('data.kind', 'booking.disputed')->data['message']);
    }

    public function test_report_photo_rules(): void
    {
        $booking = $this->markedDone();

        $this->report($booking, photos: 6)->assertJsonValidationErrors(['images' => 'You can add up to 5 photos.']);
        $this->upload('resident@demo.com', "/api/bookings/{$booking->id}/report-problem", [
            'reason' => 'damage', 'details' => 'The window frame is cracked.',
            'images' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')],
        ])->assertJsonValidationErrors('images.0');
        $this->upload('resident@demo.com', "/api/bookings/{$booking->id}/report-problem", [
            'reason' => 'damage', 'details' => 'The window frame is cracked.',
            'images' => [UploadedFile::fake()->image('big.jpg')->size(6000)],
        ])->assertJsonValidationErrors(['images.0' => 'Each photo must be 5 MB or smaller.']);

        // Without photos is fine.
        $this->report($booking)->assertOk()->assertJsonCount(0, 'data.dispute.photos');
        $this->assertSame(0, BookingImage::where('stage', 'problem')->count());
    }

    public function test_provider_answers_once_with_photos(): void
    {
        $booking = $this->markedDone();
        $this->report($booking, photos: 1)->assertOk();

        $this->answer($booking, 'Too short')->assertJsonValidationErrors('answer');
        $this->answer($booking, '')->assertJsonValidationErrors(['answer' => 'Write your side of the story.']);

        $this->travel(5)->hours();
        $this->answer($booking, 'The streaks are from rain that evening; the glass was clean when I left.', photos: 2)->assertOk()
            ->assertJsonPath('data.dispute.answer.text', 'The streaks are from rain that evening; the glass was clean when I left.')
            ->assertJsonCount(2, 'data.dispute.answer.photos')
            ->assertJsonPath('data.dispute.answer.at', now()->toIso8601String())
            ->assertJsonPath('data.dispute.answerBy', null)
            ->assertJsonPath('data.can.answerReport', false)
            ->assertJsonPath('message', 'Your answer was sent. LingkodHub will read both sides before deciding.');

        $this->answer($booking, 'Adding more to my answer here.')->assertStatus(409)
            ->assertJsonPath('message', 'You have already answered this report.');
        $this->assertContains('booking.dispute-answered', $this->kinds('resident@demo.com'));
        $this->assertContains('dispute.answered', $this->kinds('admin@demo.com'));

        // Both sides and the admin see the answer.
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.dispute.answer.text', 'The streaks are from rain that evening; the glass was clean when I left.')
            ->assertJsonCount(2, 'data.dispute.answer.photos')
            ->assertJsonCount(1, 'data.dispute.photos');
        $this->as('admin@demo.com')->getJson('/api/admin/disputes')
            ->assertJsonPath('data.0.answer.text', 'The streaks are from rain that evening; the glass was clean when I left.')
            ->assertJsonCount(1, 'data.0.photos')
            ->assertJsonCount(2, 'data.0.answer.photos');
    }

    public function test_answer_rules(): void
    {
        $booking = $this->markedDone();
        $this->answer($booking, 'There is nothing to answer yet.')->assertNotFound();

        $this->report($booking)->assertOk();
        $this->answer($booking, 'Answering for another business.', email: 'resident@demo.com')->assertForbidden();

        $this->resolve($booking, ['outcome' => 'completed', 'notes' => 'The photos show clean windows.'])->assertOk();
        $this->answer($booking, 'Answering after the decision.')->assertStatus(409)
            ->assertJsonPath('message', 'This report has already been resolved.');
    }

    public function test_report_after_completion_keeps_the_job_completed(): void
    {
        $booking = $this->completed();
        $this->assertNotNull($booking->completed_at);
        $until = $booking->completed_at->copy()->addDays(7);

        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.can.report', true)
            ->assertJsonPath('data.reportUntil', $until->toIso8601String());

        $this->travel(6)->days();
        $this->report($booking, photos: 1)->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.dispute.afterCompletion', true)
            ->assertJsonPath('data.dispute.status', 'open')
            ->assertJsonPath('data.can.report', false)
            ->assertJsonPath('data.reportUntil', null)
            ->assertJsonPath('message', 'Problem reported. The provider can answer, and LingkodHub will look into it and get back to you.');

        $this->assertContains('booking.disputed-late', $this->kinds('provider@demo.com'));
        $adminNotice = User::firstWhere('email', 'admin@demo.com')->notifications()->get()->firstWhere('data.kind', 'dispute.opened');
        $this->assertSame('Problem reported after a job', $adminNotice->data['title']);
        $this->assertStringContainsString('after it was completed', $adminNotice->data['message']);

        // One report per booking.
        $this->report($booking)->assertStatus(409)->assertJsonPath('message', 'You have already reported a problem with this booking.');
    }

    public function test_late_reports_close_after_seven_days(): void
    {
        $booking = $this->completed();

        $this->travel(7)->days();
        $this->travel(1)->minutes();
        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")->assertJsonPath('data.can.report', false);
        $this->report($booking)->assertStatus(409)
            ->assertJsonPath('message', 'Problems can be reported up to 7 days after the job is completed.');
        $this->assertSame(0, BookingDispute::count());
    }

    public function test_a_resolved_report_blocks_a_second_one_after_completion(): void
    {
        $booking = $this->markedDone();
        $this->report($booking)->assertOk();
        $this->resolve($booking, ['outcome' => 'completed', 'notes' => 'The work was done.'])->assertOk();
        $this->assertNotNull($booking->refresh()->completed_at);

        $this->as('resident@demo.com')->getJson("/api/bookings/{$booking->id}")->assertJsonPath('data.can.report', false);
        $this->report($booking)->assertStatus(409);
    }

    public function test_admin_closes_a_late_report_without_changes(): void
    {
        $booking = $this->completed();
        $this->report($booking)->assertOk();

        $this->resolve($booking, ['outcome' => 'cancelled', 'notes' => 'Cancel it.'])
            ->assertJsonValidationErrors(['outcome' => 'stays completed']);

        $this->resolve($booking, ['outcome' => 'completed', 'notes' => 'Rain streaks are not the provider\'s fault.'])->assertOk()
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.afterCompletion', true)
            ->assertJsonPath('data.priceReduction', null)
            ->assertJsonPath('message', 'Closed: the job stays completed with no change.');

        $this->assertSame('completed', $booking->refresh()->status);
        $this->assertSame('400.00', $booking->total_amount);
        $this->assertSame(0, Refund::count());
        $this->assertContains('booking.resolved-late', $this->kinds('resident@demo.com'));
        $this->assertContains('booking.resolved-late', $this->kinds('provider@demo.com'));
    }

    public function test_admin_sends_back_up_to_the_whole_service_price_on_a_late_report(): void
    {
        $booking = $this->completed();
        $this->assertSame(370, (int) $this->balance()['ewalletEarnings']);
        $this->report($booking)->assertOk();

        $this->resolve($booking, ['outcome' => 'partial', 'amount' => 371, 'notes' => 'Too much.'])
            ->assertJsonValidationErrors(['amount' => 'at most the service price (₱370.00)']);

        $this->resolve($booking, ['outcome' => 'partial', 'amount' => 370, 'notes' => 'The windows had to be cleaned again by someone else.'])
            ->assertOk()
            ->assertJsonPath('data.priceReduction', 370)
            ->assertJsonPath('data.booking.totalAmount', 30)
            ->assertJsonPath('data.booking.status', 'completed')
            ->assertJsonPath('data.booking.refunds.0.amount', 370)
            ->assertJsonPath('message', fn ($m) => str_contains($m, '₱370.00 goes back') && str_contains($m, 'Refunds due'));

        $this->assertSame('completed', $booking->refresh()->status);
        $this->assertSame('370.00', Refund::sole()->amount);
        $this->assertSame(Refund::SOURCE_DISPUTE, Refund::sole()->source);
        $this->assertSame(0, (int) $this->balance()['ewalletEarnings']); // LingkodHub keeps the ₱30 fee
        $this->assertContains('refund.due', $this->kinds('resident@demo.com'));
        $message = User::firstWhere('email', 'provider@demo.com')->notifications()->get()
            ->firstWhere('data.kind', 'booking.resolved-late')->data['message'];
        $this->assertStringContainsString('sent back from your earnings', $message);
    }

    public function test_completed_at_is_kept_when_jobs_are_confirmed_automatically(): void
    {
        $booking = $this->markedDone();
        $this->travel(49)->hours();
        $this->artisan('bookings:sweep')->assertSuccessful();

        $booking->refresh();
        $this->assertSame('completed', $booking->status);
        $this->assertSame(now()->toIso8601String(), $booking->completed_at->toIso8601String());
    }
}
