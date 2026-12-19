<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\ProviderRequest;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AddsWorkPhotos;
use Tests\TestCase;

/** Providers ask for a new business name or a new catalogue service; admins approve or decline. */
class ProviderRequestsTest extends TestCase
{
    use AddsWorkPhotos;
    use RefreshDatabase;

    private ProviderProfile $santos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // resident Juan, provider Santos Home Services (Window Cleaning 370), admin
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));
        $this->santos = ProviderProfile::firstWhere('business_name', 'Santos Home Services');
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function askName(string $name, string $email = 'provider@demo.com')
    {
        return $this->as($email)->postJson('/api/provider/requests/business-name', ['name' => $name, 'reason' => 'We added aircon work.']);
    }

    private function suggest(array $overrides = [])
    {
        return $this->as('provider@demo.com')->postJson('/api/provider/requests/service', [
            'category_id' => ServiceCategory::firstWhere('slug', 'cleaning')?->id ?? ServiceCategory::first()->id,
            'name' => 'Sofa Cleaning',
            'description' => 'Deep cleaning of fabric sofas with a wet vacuum, stain treatment included.',
            'pricing' => 'unit',
            'price_unit' => 'seat',
            'price' => 350,
            'duration_from' => 30,
            'duration_to' => 45,
            'reason' => 'Residents keep asking for it.',
            ...$overrides,
        ]);
    }

    private function approve(int $id, array $fields = [])
    {
        return $this->as('admin@demo.com')->postJson("/api/admin/requests/{$id}/approve", $fields);
    }

    private function serviceFields(array $overrides = []): array
    {
        return [
            'category_id' => ServiceCategory::first()->id,
            'name' => 'Sofa Cleaning',
            'description' => 'Deep cleaning of fabric sofas with a wet vacuum, stain treatment included.',
            'pricing' => 'unit',
            'price_unit' => 'seat',
            'max_quantity' => 8,
            'min_price' => 200,
            'max_price' => 500,
            'base_price' => 300,
            'duration_from' => 30,
            'duration_to' => 45,
            ...$overrides,
        ];
    }

    private function kinds(string $email): array
    {
        return User::firstWhere('email', $email)->notifications()->get()->pluck('data.kind')->all();
    }

    private function book(string $time): int
    {
        return $this->as('resident@demo.com')->postJson('/api/bookings', [
            'provider_service_id' => $this->santos->providerServices()->whereHas('service', fn ($q) => $q->where('name', 'Window Cleaning'))->value('id'),
            'booking_date' => '2026-12-14',
            'booking_time' => $time,
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Front windows.',
            'payment_method' => 'cash',
        ])->assertCreated()->json('data.id');
    }

    private function otherProvider(string $name, string $status = 'approved'): ProviderProfile
    {
        $user = User::create([
            'email' => 'other@demo.com', 'first_name' => 'Ana', 'last_name' => 'Reyes', 'role' => 'provider',
            'password' => 'demo123', 'phone' => '09170000009', 'status' => 'active',
        ]);

        return $user->providerProfile()->create([
            'business_name' => $name, 'business_phone' => '09170000009', 'barangay_id' => Barangay::first()->id,
            'address' => '1 Test St', 'postal_code' => '8000', 'verification_status' => $status, 'is_verified' => $status === 'approved',
        ]);
    }

    public function test_name_change_is_approved_and_finished_bookings_keep_the_old_name(): void
    {
        // One finished job, one still waiting.
        $done = $this->book('09:00');
        foreach (['accept', 'start', 'complete'] as $action) {
            if ($action === 'complete') {
                $this->addAfterPhoto($done);
            }
            $this->as('provider@demo.com')->postJson("/api/provider/bookings/{$done}/{$action}")->assertOk();
        }
        $this->as('resident@demo.com')->postJson("/api/bookings/{$done}/confirm")->assertOk();
        $open = $this->book('14:00');

        $id = $this->askName('  Santos   Aircon & Home  ')->assertCreated()
            ->assertJsonPath('meta.name.canAsk', false)
            ->assertJsonPath('data.0.details.requestedName', 'Santos Aircon & Home')
            ->assertJsonPath('data.0.details.currentName', 'Santos Home Services')
            ->json('data.0.id');
        $this->assertContains('provider-request.submitted', $this->kinds('admin@demo.com'));
        $this->as('admin@demo.com')->getJson('/api/admin/attention')->assertJsonPath('data.requests', 1);

        // Only one open request.
        $this->askName('Another Name')->assertStatus(409);

        $this->approve($id, ['note' => 'Looks good.'])->assertOk()->assertJsonPath('data.status', 'approved');

        $this->santos->refresh();
        $this->assertSame('Santos Aircon & Home', $this->santos->business_name);
        $this->assertSame('Santos Home Services', $this->santos->previous_business_name);
        $this->assertContains('provider-request.approved', $this->kinds('provider@demo.com'));

        // The finished booking keeps the old name (and its receipt); the open one follows the new name.
        $this->as('resident@demo.com')->getJson("/api/bookings/{$done}")->assertJsonPath('data.provider.businessName', 'Santos Home Services');
        $this->as('resident@demo.com')->getJson("/api/bookings/{$open}")->assertJsonPath('data.provider.businessName', 'Santos Aircon & Home');

        // Public page says "formerly", and the old name still finds the business.
        $this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}")
            ->assertJsonPath('data.businessName', 'Santos Aircon & Home')
            ->assertJsonPath('data.formerName', 'Santos Home Services');
        $this->as('resident@demo.com')->getJson('/api/providers?q=home services')->assertJsonPath('data.0.id', $this->santos->id);

        // 30-day wait before another change; then allowed. "Formerly" goes after 90 days.
        $this->askName('Santos Again')->assertStatus(409)->assertJsonFragment(['message' => 'You changed your business name on Dec 14, 2026. You can ask for another change from Jan 13, 2027.']);
        $this->travel(31)->days();
        $this->askName('Santos Again')->assertCreated();
        $this->travel(60)->days();
        $this->as('resident@demo.com')->getJson("/api/providers/{$this->santos->id}")->assertJsonPath('data.formerName', null);
    }

    public function test_name_rules(): void
    {
        $this->otherProvider('Davao Fix-It');

        $this->askName('santos home services')->assertUnprocessable()->assertJsonValidationErrors(['name' => 'already your business name']);
        $this->askName('DAVAO FIX-IT')->assertUnprocessable()->assertJsonValidationErrors(['name' => 'Another provider already uses this name.']);
        $this->askName('ab')->assertUnprocessable()->assertJsonValidationErrors('name');

        // A provider whose application isn't approved can't ask yet.
        ProviderProfile::firstWhere('business_name', 'Davao Fix-It')->update(['verification_status' => 'pending']);
        $this->askName('New Fix-It Name', 'other@demo.com')->assertStatus(409);

        // Only admins answer.
        $id = $this->askName('Santos Aircon')->assertCreated()->json('data.0.id');
        $this->as('provider@demo.com')->postJson("/api/admin/requests/{$id}/approve")->assertForbidden();
        $this->as('provider@demo.com')->getJson('/api/admin/requests')->assertForbidden();
    }

    public function test_decline_needs_a_note_and_the_provider_can_ask_again(): void
    {
        $id = $this->askName('Santos Aircon')->assertCreated()->json('data.0.id');

        $this->as('admin@demo.com')->postJson("/api/admin/requests/{$id}/decline", ['note' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->as('admin@demo.com')->postJson("/api/admin/requests/{$id}/decline", ['note' => 'Please use the name on your DTI permit.'])
            ->assertOk()->assertJsonPath('data.status', 'declined')->assertJsonPath('data.adminNote', 'Please use the name on your DTI permit.');

        $this->assertSame('Santos Home Services', $this->santos->fresh()->business_name);
        $note = User::firstWhere('email', 'provider@demo.com')->notifications()->first()->data;
        $this->assertSame('provider-request.declined', $note['kind']);
        $this->assertStringContainsString('DTI permit', $note['message']);

        // Already answered.
        $this->approve($id)->assertStatus(409);
        // No wait after a decline.
        $this->askName('Santos Aircon Services')->assertCreated();
    }

    public function test_withdraw(): void
    {
        $id = $this->askName('Santos Aircon')->assertCreated()->json('data.0.id');
        $this->otherProvider('Davao Fix-It');

        $this->as('other@demo.com')->postJson("/api/provider/requests/{$id}/withdraw")->assertNotFound();
        $this->as('provider@demo.com')->postJson("/api/provider/requests/{$id}/withdraw")->assertOk()
            ->assertJsonPath('data.0.status', 'withdrawn')->assertJsonPath('meta.name.canAsk', true);
        $this->as('provider@demo.com')->postJson("/api/provider/requests/{$id}/withdraw")->assertStatus(409);
        $this->approve($id)->assertStatus(409);
        $this->as('admin@demo.com')->getJson('/api/admin/attention')->assertJsonPath('data.requests', 0);
        $this->as('admin@demo.com')->getJson('/api/admin/requests?status=decided')->assertJsonCount(1, 'data');
    }

    public function test_suggested_service_is_added_to_the_catalogue_and_the_provider(): void
    {
        $id = $this->suggest()->assertCreated()
            ->assertJsonPath('data.0.details.duration', '30–45 mins')
            ->assertJsonPath('data.0.details.priceUnit', 'seat')
            ->json('data.0.id');
        $this->assertContains('provider-request.submitted', $this->kinds('admin@demo.com'));

        $this->as('admin@demo.com')->getJson('/api/admin/requests?type=new_service')
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.counts.new_service', 1)
            ->assertJsonPath('data.0.provider.businessName', 'Santos Home Services');

        // The admin's details are checked.
        $this->approve($id, $this->serviceFields(['base_price' => 900]))->assertUnprocessable()->assertJsonValidationErrors('base_price');
        $this->approve($id, $this->serviceFields(['price_unit' => null]))->assertUnprocessable()->assertJsonValidationErrors('price_unit');
        $this->approve($id, $this->serviceFields(['name' => 'Window Cleaning']))->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->approve($id, $this->serviceFields(['name' => 'Sofa & Couch Cleaning']))->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.service.name', 'Sofa & Couch Cleaning');

        $service = Service::firstWhere('name', 'Sofa & Couch Cleaning');
        $this->assertSame('30–45 mins', $service->estimated_duration);
        $this->assertSame(45, $service->duration_minutes);
        $this->assertSame('seat', $service->price_unit);
        $this->assertSame(8, $service->max_quantity);
        $this->assertTrue($service->isPerUnit());

        // On the provider's services at their price, and in the catalogue for everyone.
        $mine = $this->santos->providerServices()->where('service_id', $service->id)->first();
        $this->assertEquals(350, $mine->price);
        $this->assertTrue($mine->is_available);
        $this->assertContains('Sofa & Couch Cleaning', collect($this->as('resident@demo.com')->getJson('/api/service-categories')->json('data'))
            ->flatMap(fn ($c) => collect($c['services'])->pluck('name'))->all());
        $this->assertStringContainsString('₱350', User::firstWhere('email', 'provider@demo.com')->notifications()->first()->data['message']);

        $this->approve($id, $this->serviceFields(['name' => 'Another']))->assertStatus(409);
    }

    public function test_quote_based_suggestion_and_price_moved_inside_the_range(): void
    {
        $id = $this->suggest(['name' => 'Roof Leak Check', 'pricing' => 'quote', 'price_unit' => null, 'price' => 800, 'duration_from' => 60, 'duration_to' => 120])
            ->assertCreated()->json('data.0.id');

        $this->approve($id, $this->serviceFields([
            'name' => 'Roof Leak Repair', 'pricing' => 'quote', 'price_unit' => null, 'max_quantity' => null,
            'min_price' => 800, 'max_price' => 5000, 'base_price' => 2000,
            'inspection_min_price' => 200, 'inspection_max_price' => 500,
            'duration_from' => 60, 'duration_to' => 120,
        ]))->assertOk();

        $service = Service::firstWhere('name', 'Roof Leak Repair');
        $this->assertTrue($service->isQuoteBased());
        $this->assertFalse($service->isPerUnit());
        $this->assertSame('1–2 hours', $service->estimated_duration);
        // 800 asked as the inspection fee; the most allowed is 500.
        $this->assertEquals(500, $this->santos->providerServices()->where('service_id', $service->id)->value('price'));
        $this->assertStringContainsString('closest price inside the allowed range', User::firstWhere('email', 'provider@demo.com')->notifications()->first()->data['message']);
    }

    public function test_suggestion_rules(): void
    {
        $this->suggest(['price_unit' => null])->assertUnprocessable()->assertJsonValidationErrors('price_unit');
        $this->suggest(['duration_from' => 60, 'duration_to' => 30])->assertUnprocessable()->assertJsonValidationErrors('duration_to');
        $this->suggest(['duration_to' => 50])->assertUnprocessable()->assertJsonValidationErrors('duration_to');
        $this->suggest(['description' => 'Too short'])->assertUnprocessable()->assertJsonValidationErrors('description');
        $this->suggest(['name' => 'window cleaning'])->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Window Cleaning is already in the catalogue. Add it from "Add a service" instead.']);

        $this->suggest()->assertCreated();
        $this->suggest(['name' => 'SOFA cleaning'])->assertUnprocessable()->assertJsonValidationErrors(['name' => 'You already suggested']);
        $this->suggest(['name' => 'Mattress Cleaning'])->assertCreated();
        $this->suggest(['name' => 'Carpet Shampoo'])->assertCreated()->assertJsonPath('meta.services.canSuggest', false);
        $this->suggest(['name' => 'Curtain Cleaning'])->assertStatus(409);
    }

    public function test_duration_labels_match_the_catalogue_style(): void
    {
        $this->assertSame('30–45 mins', Service::durationLabel(30, 45));
        $this->assertSame('45 mins–1 hour', Service::durationLabel(45, 60));
        $this->assertSame('1–2 hours', Service::durationLabel(60, 120));
        $this->assertSame('1.5–3 hours', Service::durationLabel(90, 180));
        $this->assertSame('30 mins–1.5 hours', Service::durationLabel(30, 90));
        $this->assertSame('1 hour', Service::durationLabel(60, 60));
        $this->assertSame('20 mins', Service::durationLabel(20, 20));
    }
}
