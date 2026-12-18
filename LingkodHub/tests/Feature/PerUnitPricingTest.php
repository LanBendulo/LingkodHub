<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ProviderService;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PerUnitPricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class); // Santos Home Services: Window Cleaning 370 (per job), Faucet Repair 320 (per faucet)
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', Booking::TIMEZONE));
        Setting::put('platform_fee', 25);
    }

    private function offer(string $service): ProviderService
    {
        return ProviderService::query()
            ->whereHas('service', fn ($q) => $q->where('name', $service))
            ->whereHas('provider', fn ($q) => $q->where('business_name', 'Santos Home Services'))
            ->firstOrFail();
    }

    private function book(string $service, array $extra = [])
    {
        $token = User::firstWhere('email', 'resident@demo.com')->createToken('t')->plainTextToken;

        return $this->withToken($token)->postJson('/api/bookings', [
            'provider_service_id' => $this->offer($service)->id,
            'booking_date' => '2026-12-16',
            'booking_time' => '10:00',
            'address' => '12 Rizal St',
            'barangay' => 'Buhangin Proper',
            'notes' => 'Kitchen and bathroom faucets drip.',
            'payment_method' => 'cash',
            ...$extra,
        ]);
    }

    public function test_catalog_says_how_each_service_is_priced(): void
    {
        $services = collect($this->getJson('/api/service-categories')->assertOk()->json('data'))
            ->flatMap(fn ($c) => $c['services'])->keyBy('name');

        $this->assertSame('aircon', $services['Split-Type Cleaning']['priceUnit']);
        $this->assertSame('aircons', $services['Split-Type Cleaning']['priceUnitPlural']);
        $this->assertSame(10, $services['Split-Type Cleaning']['maxQuantity']);
        $this->assertSame('switches', $services['Switch Replacement']['priceUnitPlural']);
        $this->assertNull($services['Window Cleaning']['priceUnit']);
        $this->assertSame(1, $services['Window Cleaning']['maxQuantity']);
    }

    public function test_provider_profile_lists_the_unit_with_each_price(): void
    {
        $provider = $this->offer('Faucet Repair')->provider_id;
        $token = User::firstWhere('email', 'resident@demo.com')->createToken('t')->plainTextToken;
        $services = collect($this->withToken($token)->getJson("/api/providers/{$provider}")->assertOk()->json('data.services'))->keyBy('name');

        $this->assertSame('faucet', $services['Faucet Repair']['priceUnit']);
        $this->assertNull($services['Window Cleaning']['priceUnit']);
    }

    public function test_booking_several_units_multiplies_the_price(): void
    {
        $response = $this->book('Faucet Repair', ['quantity' => 3])->assertCreated();

        $response->assertJsonPath('data.quantity', 3)
            ->assertJsonPath('data.unitPrice', 320)
            ->assertJsonPath('data.priceUnit', 'faucet')
            ->assertJsonPath('data.quantityLabel', '3 faucets')
            ->assertJsonPath('data.servicePrice', 960)
            ->assertJsonPath('data.platformFee', 25)
            ->assertJsonPath('data.totalAmount', 985);

        $booking = Booking::findOrFail($response->json('data.id'));
        $this->assertSame(985.0, (float) $booking->payment->amount);

        $notice = $this->offer('Faucet Repair')->provider->user->notifications()->first();
        $this->assertStringContainsString('Faucet Repair for 3 faucets on', $notice->data['message']);
    }

    public function test_one_unit_is_the_default(): void
    {
        $this->book('Faucet Repair')->assertCreated()
            ->assertJsonPath('data.quantity', 1)
            ->assertJsonPath('data.quantityLabel', '1 faucet')
            ->assertJsonPath('data.totalAmount', 345);
    }

    public function test_quantity_cannot_go_over_the_service_limit_or_below_one(): void
    {
        $this->book('Faucet Repair', ['quantity' => 11])
            ->assertStatus(422)
            ->assertJsonPath('errors.quantity.0', 'You can book up to 10 faucets at a time. For more, please make another booking.');

        $this->book('Faucet Repair', ['quantity' => 0])->assertStatus(422)->assertJsonValidationErrors('quantity');
        $this->assertSame(0, Booking::count());
    }

    public function test_quantity_is_ignored_for_a_job_priced_as_a_whole(): void
    {
        $this->book('Window Cleaning', ['quantity' => 4])->assertCreated()
            ->assertJsonPath('data.quantity', 1)
            ->assertJsonPath('data.priceUnit', null)
            ->assertJsonPath('data.quantityLabel', null)
            ->assertJsonPath('data.totalAmount', 395);
    }

    public function test_a_later_price_change_replaces_the_service_price_but_keeps_what_was_booked(): void
    {
        $id = $this->book('Faucet Repair', ['quantity' => 2])->assertCreated()->json('data.id');
        $booking = Booking::findOrFail($id);
        $booking->update(['total_amount' => 900 + 25]); // as after an approved price change

        $token = User::firstWhere('email', 'resident@demo.com')->createToken('t')->plainTextToken;
        $this->withToken($token)->getJson("/api/bookings/{$id}")->assertOk()
            ->assertJsonPath('data.quantityLabel', '2 faucets')
            ->assertJsonPath('data.unitPrice', 320)
            ->assertJsonPath('data.servicePrice', 900);
    }
}
