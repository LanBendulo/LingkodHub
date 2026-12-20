<?php

namespace Database\Seeders;

use App\Models\Barangay;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo accounts used by the "Quick Login" buttons on the login page.
 * For local development only: every account uses the password "demo123".
 * Needs BarangaySeeder and ServiceCatalogSeeder to have run first.
 */
class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['email' => 'resident@demo.com', 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'role' => 'resident'],
            ['email' => 'provider@demo.com', 'first_name' => 'Maria', 'last_name' => 'Santos', 'role' => 'provider'],
            ['email' => 'admin@demo.com', 'first_name' => 'Admin', 'last_name' => 'User', 'role' => 'admin'],
        ];

        $users = [];
        foreach ($accounts as $account) {
            $users[$account['role']] = User::updateOrCreate(['email' => $account['email']], $account + [
                'password' => 'demo123', // hashed by the User model's "hashed" cast
                'phone' => '09170000000',
                'status' => 'active',
                'email_verified_at' => now(),
                'email_notifications' => false, // made-up address (demo.com is someone else's domain): never email it
            ]);
        }

        $barangay = Barangay::where('name', 'Buhangin Proper')->firstOrFail();

        $users['resident']->residentProfile()->updateOrCreate([], [
            'barangay_id' => $barangay->id,
            'house_no' => '123',
            'street' => 'Demo St',
            'city' => 'Davao City',
            'province' => 'Davao del Sur',
            'postal_code' => '8000',
        ]);

        // An approved provider with a few services, so provider pages have real data.
        $provider = $users['provider']->providerProfile()->updateOrCreate([], [
            'business_name' => 'Santos Home Services',
            'business_phone' => '09170000001',
            'barangay_id' => $barangay->id,
            'address' => '45 Demo Ave',
            'postal_code' => '8000',
            'bio' => 'Plumbing and electrical repairs, and window cleaning, for homes in Davao City.',
            'introduction' => 'Licensed technician with 8 years of experience.',
            'experience_years' => 8,
            'is_verified' => true,
            'verification_status' => 'approved',
        ]);

        // Window Cleaning: a price for the job. Faucet and Outlet Repair: per unit.
        // Leak Repair: inspection then quote (250 is the inspection fee).
        foreach (['Window Cleaning' => 370, 'Faucet Repair' => 320, 'Outlet Repair' => 300, 'Leak Repair' => 250] as $name => $price) {
            $provider->providerServices()->updateOrCreate(
                ['service_id' => Service::where('name', $name)->value('id')],
                ['price' => $price, 'is_available' => true],
            );
        }

        $provider->serviceAreas()->syncWithoutDetaching([$barangay->id]);

        $provider->applications()->firstOrCreate([], [
            'application_status' => 'approved',
            'submitted_at' => now(),
            'reviewed_by' => $users['admin']->id,
            'reviewed_at' => now(),
            'remarks' => 'Demo account',
        ]);
    }
}
