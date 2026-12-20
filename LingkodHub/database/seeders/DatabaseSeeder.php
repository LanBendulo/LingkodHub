<?php

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\Concerns\ClearsUploads;
use Illuminate\Database\Seeder;

/**
 * php artisan migrate --seed (or migrate:fresh --seed): Davao City's barangays, the service catalog and the three
 * demo accounts (password demo123). For a richer demo add `php artisan db:seed --class=DemoDataSeeder`; for a real
 * system with no demo accounts use `php artisan migrate:fresh --seeder=CleanStartSeeder` instead.
 */
class DatabaseSeeder extends Seeder
{
    use ClearsUploads;

    public function run(): void
    {
        // A database without accounts was just created or wiped: files left from before belong to nobody.
        if (! User::query()->exists() && ($removed = $this->clearUploads())) {
            $this->command?->info("Removed {$removed} uploaded files left from the old database.");
        }

        $this->call([
            BarangaySeeder::class,
            ServiceCatalogSeeder::class,
            DemoUserSeeder::class,
            DemoProviderDocumentsSeeder::class,
        ]);
    }
}
