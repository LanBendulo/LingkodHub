<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\ProviderProfile;
use Database\Seeders\BarangaySeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BarangayTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_official_182_barangays_are_listed_once_each_in_natural_order(): void
    {
        $data = $this->getJson('/api/barangays')->assertOk()->json('data');

        $this->assertCount(182, $data);
        $this->assertCount(182, array_unique(array_column($data, 'name')));
        $this->assertSame(['1-A (Poblacion)', '2-A (Poblacion)', '3-A (Poblacion)'], array_column(array_slice($data, 0, 3), 'name'));

        $perDistrict = array_count_values(array_column($data, 'district'));
        ksort($perDistrict);
        $this->assertSame([
            'Agdao District' => 11, 'Baguio District' => 8, 'Buhangin District' => 13, 'Bunawan District' => 9,
            'Calinan District' => 19, 'Marilog District' => 12, 'Paquibato District' => 13, 'Poblacion District' => 40,
            'Talomo District' => 14, 'Toril District' => 25, 'Tugbok District' => 18,
        ], $perDistrict);

        $districtOf = array_column($data, 'district', 'name');
        $this->assertSame('Buhangin District', $districtOf['Mandug']);
        $this->assertSame('Talomo District', $districtOf['Catalunan Grande']);
        $this->assertSame('Tugbok District', $districtOf['Mintal']);
    }

    public function test_an_old_list_is_repaired_without_losing_what_points_at_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $santos = ProviderProfile::firstWhere('business_name', 'Santos Home Services');

        // What the old list looked like: wrong districts, aliases, repeats and places that are not barangays.
        Barangay::where('name', 'Baguio Proper')->delete();
        $baguio = Barangay::create(['name' => 'Baguio', 'district' => 'Calinan District']);
        Barangay::where('name', 'Mandug')->update(['district' => 'Agdao District']);
        $pampangaCopy = Barangay::create(['name' => 'Pampanga (Tugbok)', 'district' => 'Tugbok District']);
        $usedExtra = Barangay::create(['name' => 'Laging Handa', 'district' => 'Agdao District']);
        Barangay::create(['name' => 'Shrine Hills', 'district' => 'Talomo District']);
        $pampanga = Barangay::firstWhere('name', 'Pampanga');
        $santos->serviceAreas()->attach([$pampangaCopy->id, $pampanga->id, $usedExtra->id, $baguio->id]);

        (new BarangaySeeder)->run();
        (new BarangaySeeder)->run(); // safe to run again

        $this->assertSame('Baguio Proper', $baguio->fresh()->name);
        $this->assertSame('Baguio District', $baguio->fresh()->district);
        $this->assertSame('Buhangin District', Barangay::firstWhere('name', 'Mandug')->district);
        $this->assertNull(Barangay::firstWhere('name', 'Pampanga (Tugbok)'));
        $this->assertNull(Barangay::firstWhere('name', 'Shrine Hills'));
        $this->assertNotNull(Barangay::firstWhere('name', 'Laging Handa'), 'in use, so kept');
        $this->assertSame(183, Barangay::count());

        $areas = $santos->serviceAreas()->pluck('name')->sort()->values()->all();
        $this->assertSame(['Baguio Proper', 'Buhangin Proper', 'Laging Handa', 'Pampanga'], $areas);
    }
}
