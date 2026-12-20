<?php

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\Concerns\ClearsUploads;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

/**
 * A real start with no demo accounts: Davao City's barangays, the service catalog and one admin account (yours).
 * Residents and providers then sign up through the app.
 *
 *   php artisan migrate:fresh --seeder=CleanStartSeeder
 *
 * migrate:fresh deletes every table first, so this wipes the database: back it up before (see the README).
 * Uploaded files left from the old database are deleted too.
 *
 * It asks for the admin's name, email, phone and password. To run it without questions (for example on a server),
 * set ADMIN_FIRST_NAME, ADMIN_LAST_NAME, ADMIN_EMAIL, ADMIN_PHONE and ADMIN_PASSWORD in the environment for that one command;
 * don't leave the password in .env afterwards.
 */
class CleanStartSeeder extends Seeder
{
    use ClearsUploads;

    public function run(): void
    {
        if (User::withTrashed()->exists()) {
            throw new RuntimeException('This database already has accounts. CleanStartSeeder only runs on an empty database: '
                .'php artisan migrate:fresh --seeder=CleanStartSeeder');
        }

        $admin = $this->adminDetails();

        $this->call([BarangaySeeder::class, ServiceCatalogSeeder::class]);

        if ($removed = $this->clearUploads()) {
            $this->command?->info("Removed {$removed} uploaded files left from the old database.");
        }

        $user = User::create([
            'first_name' => $admin['first_name'],
            'last_name' => $admin['last_name'],
            'email' => $admin['email'],
            'phone' => $admin['phone'],
            'password' => $admin['password'], // hashed by the User model's "hashed" cast
            'role' => 'admin',
            'status' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->command?->info("Ready. Sign in as {$user->email} with the password you chose.");
    }

    /** @return array{first_name: string, last_name: string, email: string, phone: string, password: string} */
    private function adminDetails(): array
    {
        $rules = [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'regex:/^(\+63|0)[0-9]{10}$/'],
            'password' => ['required', Password::min(8)],
        ];
        $messages = ['phone.regex' => 'Enter a mobile number like 09171234567.'];
        $fromEnv = [
            'first_name' => env('ADMIN_FIRST_NAME'),
            'last_name' => env('ADMIN_LAST_NAME'),
            'email' => env('ADMIN_EMAIL'),
            'phone' => env('ADMIN_PHONE'),
            'password' => env('ADMIN_PASSWORD'),
        ];

        $interactive = $this->command && ! $this->command->option('no-interaction');
        if (! $interactive || ! in_array(null, $fromEnv, true)) {
            $validator = Validator::make($fromEnv, $rules, $messages);
            if ($validator->fails()) {
                throw new RuntimeException('Set ADMIN_FIRST_NAME, ADMIN_LAST_NAME, ADMIN_EMAIL, ADMIN_PHONE and ADMIN_PASSWORD, or run it in a terminal '
                    .'to be asked for them. '.implode(' ', $validator->errors()->all()));
            }

            return array_map(fn ($value) => trim((string) $value), $fromEnv);
        }

        $this->command->info('Create the admin account (this is how you will sign in).');
        $details = [];
        foreach (['first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'phone' => 'Mobile number'] as $field => $label) {
            $details[$field] = $this->askUntilValid(fn () => trim((string) $this->command->ask($label, $fromEnv[$field])), $field, $rules, $messages);
        }
        $details['password'] = $this->askUntilValid(function () {
            $password = (string) $this->command->secret('Password (at least 8 characters)');
            if ($password !== (string) $this->command->secret('Type the password again')) {
                $this->command->error('The two passwords are different. Try again.');

                return null;
            }

            return $password;
        }, 'password', $rules, $messages);

        return $details;
    }

    private function askUntilValid(callable $ask, string $field, array $rules, array $messages): string
    {
        while (true) {
            $value = $ask();
            if ($value === null) {
                continue; // already explained
            }
            $validator = Validator::make([$field => $value], [$field => $rules[$field]], $messages);
            if ($validator->passes()) {
                return $value;
            }
            $this->command->error($validator->errors()->first($field));
        }
    }
}
