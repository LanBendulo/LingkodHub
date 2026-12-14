<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo accounts used by the "Quick Login" buttons on the login page.
 * For local development only: every account uses the password "demo123".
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

        foreach ($accounts as $account) {
            User::updateOrCreate(['email' => $account['email']], $account + [
                'password' => 'demo123', // hashed by the User model's "hashed" cast
                'phone' => '09170000000',
                'status' => 'active',
                'email_verified_at' => now(),
            ]);
        }
    }
}
