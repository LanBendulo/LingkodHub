<?php

namespace Tests\Feature;

use App\Models\Service;
use Database\Seeders\ServiceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ServiceCategoryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_the_seeded_catalog_without_logging_in(): void
    {
        $this->seed(ServiceCatalogSeeder::class);

        $response = $this->getJson('/api/service-categories')->assertOk();

        $this->assertSame(['plumbing', 'electrical', 'house-cleaning', 'aircon-cleaning'], $response->json('data.*.slug'));
        $this->assertCount(32, $response->json('data.*.services.*'));
        $response->assertJsonPath('data.0.services.0.name', 'Leak Repair')
            ->assertJsonPath('data.0.services.0.basePrice', 900)
            ->assertJsonPath('data.0.services.0.averagePrice', null);
    }

    public function test_inactive_services_are_hidden(): void
    {
        $this->seed(ServiceCatalogSeeder::class);
        Service::where('name', 'Leak Repair')->update(['is_active' => false]);

        $names = $this->getJson('/api/service-categories')->json('data.0.services.*.name');

        $this->assertNotContains('Leak Repair', $names);
        $this->assertCount(7, $names);
    }

    public function test_average_price_comes_from_provider_prices(): void
    {
        $this->seed(ServiceCatalogSeeder::class);
        $service = Service::where('name', 'Leak Repair')->firstOrFail();

        foreach ([400, 500] as $i => $price) {
            $userId = DB::table('users')->insertGetId([
                'first_name' => "P{$i}", 'last_name' => 'Test', 'email' => "p{$i}@example.com",
                'password' => 'x', 'phone' => '0917', 'role' => 'provider',
            ]);
            $providerId = DB::table('provider_profiles')->insertGetId([
                'user_id' => $userId, 'business_name' => "Shop {$i}",
            ]);
            DB::table('provider_services')->insert([
                'provider_id' => $providerId, 'service_id' => $service->id, 'price' => $price,
            ]);
        }

        $this->getJson('/api/service-categories')
            ->assertJsonPath('data.0.services.0.averagePrice', 450);
    }

    public function test_catalog_seeder_can_run_twice_without_duplicates(): void
    {
        $this->seed(ServiceCatalogSeeder::class);
        $this->seed(ServiceCatalogSeeder::class);

        $this->assertSame(4, DB::table('service_categories')->count());
        $this->assertSame(32, DB::table('services')->count());
    }
}
