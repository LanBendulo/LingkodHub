<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Booking;
use App\Models\BookingDispute;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * User Management (suspend / reactivate / archive / restore) and the admin dashboard.
 * "Now" is Monday 2026-12-14 08:00 in Davao City.
 */
class AdminUsersTest extends TestCase
{
    use RefreshDatabase;

    private User $provider;

    private User $resident;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));
        $this->provider = User::firstWhere('email', 'provider@demo.com');
        $this->resident = User::firstWhere('email', 'resident@demo.com');
    }

    private function as(string $email): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken(User::withTrashed()->firstWhere('email', $email)->createToken('t')->plainTextToken);
    }

    private function admin(): static
    {
        return $this->as('admin@demo.com');
    }

    private function booking(string $date, string $status, string $method = 'cash', bool $paid = false): Booking
    {
        $ps = $this->provider->providerProfile->providerServices()->first();
        $booking = Booking::create([
            'resident_id' => $this->resident->residentProfile->id, 'provider_service_id' => $ps->id,
            'barangay_id' => Barangay::firstWhere('name', 'Buhangin Proper')->id,
            'booking_date' => $date, 'booking_time' => '10:00:00', 'address' => '12 Rizal St', 'notes' => 'Test',
            'platform_fee' => 20, 'total_amount' => (float) $ps->price + 20, 'status' => Booking::STATUS_PENDING,
        ]);
        $booking->history()->create(['status' => Booking::STATUS_PENDING, 'changed_by' => $this->resident->id]);
        $booking->payment()->create([
            'amount' => $booking->total_amount, 'payment_method' => $method, 'status' => $paid ? 'paid' : 'pending',
            'paid_at' => $paid ? now() : null, 'submitted_at' => $paid ? now() : null,
        ]);
        $path = match ($status) {
            Booking::STATUS_PENDING => [],
            Booking::STATUS_COMPLETED => [Booking::STATUS_CONFIRMED, Booking::STATUS_IN_PROGRESS, Booking::STATUS_FOR_CONFIRMATION, Booking::STATUS_COMPLETED],
            Booking::STATUS_DECLINED => [Booking::STATUS_DECLINED],
            default => [Booking::STATUS_CONFIRMED, ...($status === Booking::STATUS_CONFIRMED ? [] : [$status])],
        };
        foreach ($path as $step) {
            $booking->changeStatus($step, $this->provider);
        }

        return $booking->fresh();
    }

    public function test_admin_lists_and_searches_users(): void
    {
        $this->booking('2026-12-10', Booking::STATUS_COMPLETED);

        $all = $this->admin()->getJson('/api/admin/users')->assertOk();
        $this->assertSame(3, $all->json('meta.counts.all'));
        $this->assertSame(['admin' => 1, 'provider' => 1, 'resident' => 1], collect($all->json('meta.roles'))->sortKeys()->all());

        $row = collect($all->json('data'))->firstWhere('email', 'provider@demo.com');
        $this->assertSame('Santos Home Services', $row['provider']['businessName']);
        $this->assertSame(1, $row['provider']['completedJobs']);
        $this->assertTrue($row['can']['suspend']);
        $resident = collect($all->json('data'))->firstWhere('email', 'resident@demo.com');
        $this->assertSame([1, 1], [$resident['resident']['bookings'], $resident['resident']['completed']]);
        $this->assertFalse(collect($all->json('data'))->firstWhere('role', 'admin')['can']['suspend']);

        $this->admin()->getJson('/api/admin/users?q=santos')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.role', 'provider');
        $this->admin()->getJson('/api/admin/users?role=resident')->assertOk()->assertJsonCount(1, 'data');
        $this->admin()->getJson('/api/admin/users?status=suspended')->assertOk()->assertJsonCount(0, 'data');

        $this->as('resident@demo.com')->getJson('/api/admin/users')->assertForbidden();
    }

    public function test_suspending_a_provider_cancels_open_bookings_and_signs_them_out(): void
    {
        $request = $this->booking('2026-12-16', Booking::STATUS_PENDING);
        $accepted = $this->booking('2026-12-17', Booking::STATUS_CONFIRMED, 'gcash', paid: true);
        $underWay = $this->booking('2026-12-14', Booking::STATUS_IN_PROGRESS);
        $this->provider->createToken('phone');

        $this->admin()->getJson("/api/admin/users/{$this->provider->id}")
            ->assertOk()->assertJsonPath('data.affected', ['cancellable' => 2, 'underWay' => 1]);

        $this->admin()->postJson("/api/admin/users/{$this->provider->id}/suspend", ['reason' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->admin()->postJson("/api/admin/users/{$this->provider->id}/suspend", ['reason' => 'Several residents reported no-shows.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended')
            ->assertJsonPath('data.statusReason', 'Several residents reported no-shows.')
            ->assertJsonPath('data.statusChangedBy', 'Admin User')
            ->assertJsonPath('message', 'Account suspended. They were signed out. 2 bookings were cancelled and the other side was notified. 1 job is still under way: finish or cancel it in Booking Monitoring.');

        $this->assertSame(Booking::STATUS_CANCELLED, $request->fresh()->status);
        $this->assertSame('admin', $request->fresh()->cancelled_by);
        $this->assertSame('The provider is no longer available on LingkodHub.', $accepted->fresh()->cancel_reason);
        $this->assertSame(Payment::STAGE_REFUND_DUE, $accepted->fresh()->payment->stage());
        $this->assertSame(Booking::STATUS_IN_PROGRESS, $underWay->fresh()->status);
        $this->assertSame(0, $this->provider->tokens()->count());
        $this->assertSame(2, $this->resident->notifications()->where('data->kind', 'booking.cancelled-by-admin')->count());
        $this->assertTrue(ActivityLog::where('action', 'user.suspended')->exists());

        // Hidden from residents and can't log in.
        $this->as('resident@demo.com')->getJson('/api/providers')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/login', ['email' => 'provider@demo.com', 'password' => 'demo123'])->assertForbidden();
        $this->admin()->postJson("/api/admin/users/{$this->provider->id}/suspend", ['reason' => 'Again please'])->assertStatus(409);

        $this->admin()->postJson("/api/admin/users/{$this->provider->id}/reactivate")
            ->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.statusReason', null);
        $this->as('resident@demo.com')->getJson('/api/providers')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/login', ['email' => 'provider@demo.com', 'password' => 'demo123'])->assertOk();
    }

    public function test_archiving_and_restoring_an_account(): void
    {
        $underWay = $this->booking('2026-12-14', Booking::STATUS_IN_PROGRESS);
        $this->booking('2026-12-18', Booking::STATUS_CONFIRMED);

        $this->admin()->postJson("/api/admin/users/{$this->resident->id}/archive", ['reason' => 'Asked us to close the account.'])
            ->assertStatus(409)->assertJsonPath('message', 'One of their jobs is still under way. Finish or cancel it in Booking Monitoring first.');

        $underWay->changeStatus(Booking::STATUS_FOR_CONFIRMATION, $this->provider);
        $underWay->changeStatus(Booking::STATUS_COMPLETED, $this->resident);
        $this->admin()->postJson("/api/admin/users/{$this->resident->id}/archive", ['reason' => 'Asked us to close the account.'])
            ->assertOk()->assertJsonPath('data.status', 'archived')
            ->assertJsonPath('message', 'Account archived. It can be restored from the Archived tab. 1 booking was cancelled and the other side was notified.');
        $this->assertSoftDeleted('users', ['id' => $this->resident->id]);
        // The provider is told their accepted job is off.
        $this->assertSame(1, $this->provider->notifications()->where('data->kind', 'booking.cancelled-by-admin')->count());

        $this->postJson('/api/login', ['email' => 'resident@demo.com', 'password' => 'demo123'])->assertUnprocessable();
        $this->admin()->getJson('/api/admin/users')->assertJsonPath('meta.counts.archived', 1)->assertJsonCount(2, 'data');
        $this->admin()->getJson('/api/admin/users?status=archived')->assertJsonCount(1, 'data')->assertJsonPath('data.0.can.restore', true);

        // Restored accounts stay inactive until reactivated.
        $this->admin()->postJson("/api/admin/users/{$this->resident->id}/restore")->assertOk()->assertJsonPath('data.status', 'inactive');
        $this->postJson('/api/login', ['email' => 'resident@demo.com', 'password' => 'demo123'])->assertForbidden();
        $this->admin()->postJson("/api/admin/users/{$this->resident->id}/reactivate")->assertOk()->assertJsonPath('data.status', 'active');
        $this->postJson('/api/login', ['email' => 'resident@demo.com', 'password' => 'demo123'])->assertOk();
    }

    public function test_admins_cannot_be_suspended_here(): void
    {
        $admin = User::firstWhere('email', 'admin@demo.com');
        $this->admin()->postJson("/api/admin/users/{$admin->id}/suspend", ['reason' => 'Testing myself'])->assertForbidden();
        $other = User::create(['first_name' => 'Ana', 'last_name' => 'Admin', 'email' => 'ana@demo.com', 'password' => 'demo123', 'phone' => '09170000009', 'role' => 'admin', 'status' => 'active']);
        $this->admin()->postJson("/api/admin/users/{$other->id}/archive", ['reason' => 'Left the team'])
            ->assertForbidden()->assertJsonPath('message', "Admin accounts can't be suspended or archived here.");
    }

    public function test_dashboard_and_attention_counts(): void
    {
        $this->booking('2026-12-10', Booking::STATUS_COMPLETED);
        $this->booking('2026-12-14', Booking::STATUS_CONFIRMED);
        $this->booking('2026-12-15', Booking::STATUS_DECLINED);
        $paid = $this->booking('2026-12-16', Booking::STATUS_CONFIRMED, 'gcash');
        $paid->payment->update(['submitted_at' => now(), 'reference_number' => 'GC123456789']);
        $disputed = $this->booking('2026-12-13', Booking::STATUS_IN_PROGRESS);
        $disputed->changeStatus(Booking::STATUS_FOR_CONFIRMATION, $this->provider);
        $disputed->changeStatus(Booking::STATUS_DISPUTED, $this->resident);
        BookingDispute::create(['booking_id' => $disputed->id, 'reported_by' => $this->resident->id, 'reason' => 'unfinished', 'details' => 'Still leaking.', 'status' => BookingDispute::OPEN]);

        $this->admin()->getJson('/api/admin/attention')->assertOk()
            ->assertJsonPath('data', ['applications' => 0, 'payments' => 1, 'refunds' => 0, 'disputes' => 1, 'requests' => 0]);

        $data = $this->admin()->getJson('/api/admin/dashboard?range=30d')->assertOk()->json('data');
        $this->assertSame(['residents' => 1, 'providers' => 1, 'bookingsToday' => 1, 'activeBookings' => 2], $data['totals']);
        $this->assertSame(5, $data['period']['requests']);
        $this->assertSame(1, $data['period']['completed']);
        $this->assertSame(1, $data['period']['unanswered']);
        $this->assertSame(20, $data['period']['unansweredRate']);
        $this->assertEquals(20, $data['period']['platformFees']);
        $this->assertCount(30, $data['series']);
        $this->assertSame(5, end($data['series'])['requests'], 'all made "today" in test time');
        $this->assertSame('Buhangin Proper', $data['barangays'][0]['name']);
        $this->assertSame([5, 1, 1], [$data['barangays'][0]['requests'], $data['barangays'][0]['unanswered'], $data['barangays'][0]['providers']]);
        $this->assertSame(5, $data['services'][0]['requests']);
        $this->assertNotEmpty($data['activity']);

        $this->assertCount(13, $this->admin()->getJson('/api/admin/dashboard?range=90d')->json('data.series'));
        $this->admin()->getJson('/api/admin/dashboard?range=2y')->assertUnprocessable();
        $this->as('provider@demo.com')->getJson('/api/admin/dashboard')->assertForbidden();
    }
}
