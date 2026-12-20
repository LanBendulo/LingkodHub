<?php

namespace Database\Seeders;

use App\Models\Barangay;
use App\Models\Booking;
use App\Models\Message;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\Review;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\BookingNotification;
use App\Notifications\MessageNotification;
use App\Notifications\ProviderApplicationNotification;
use App\Notifications\ReviewNotification;
use App\Notifications\ReviewReplyNotification;
use App\Services\BookingCompletion;
use App\Services\PaymentService;
use App\Services\ProviderRequests;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * A lived-in demo: more residents and providers, and bookings at every step (requested, accepted, under way,
 * waiting for confirmation, completed and reviewed, cancelled, declined, disputed), with payments, chats,
 * notifications and an application and a request waiting for an admin. Dates are set around the day it is run.
 *
 *   php artisan db:seed --class=DemoDataSeeder
 *
 * Optional and for demos only: every account uses the password "demo123" and every name, phone and address is made up.
 * To remove it all again: php artisan migrate:fresh --seed (or --seeder=CleanStartSeeder for a real start).
 *
 * Bookings go through the same services and notifications the app uses, with the clock set to the moment
 * each step "happened", so timelines, receipts and notifications read like real use.
 */
class DemoDataSeeder extends Seeder
{
    /** Its first new account: when it exists, the demo data was already added. */
    private const MARKER_EMAIL = 'ana.reyes@demo.com';

    private const RESIDENTS = [
        'juan' => ['email' => 'resident@demo.com'],
        'ana' => ['email' => 'ana.reyes@demo.com', 'first_name' => 'Ana', 'last_name' => 'Reyes', 'phone' => '09171230001',
            'barangay' => 'Matina Crossing', 'house_no' => '18', 'street' => 'Mabini St'],
        'carlo' => ['email' => 'carlo.mendoza@demo.com', 'first_name' => 'Carlo', 'last_name' => 'Mendoza', 'phone' => '09171230002',
            'barangay' => 'Toril Proper', 'house_no' => '7', 'street' => 'Rizal Ave'],
        'liza' => ['email' => 'liza.bautista@demo.com', 'first_name' => 'Liza', 'last_name' => 'Bautista', 'phone' => '09171230003',
            'barangay' => 'Sasa', 'house_no' => '221', 'street' => 'Acacia St'],
    ];

    /** Approved providers. Prices are per job, or per unit for per-unit services. */
    private const PROVIDERS = [
        'reyes' => [
            'email' => 'ramon.reyes@demo.com', 'first_name' => 'Ramon', 'last_name' => 'Reyes', 'phone' => '09181230001',
            'business_name' => 'Reyes Aircon Care', 'barangay' => 'Matina Crossing', 'address' => '12 Quimpo Blvd', 'years' => 10,
            'bio' => 'Aircon cleaning and maintenance for split-type and window-type units, done neatly and on time.',
            'introduction' => 'Ten years servicing home aircons around Matina and Talomo.',
            'services' => ['Split-Type Cleaning' => 1200, 'Window-Type Cleaning' => 600, 'Basic Maintenance' => 700, 'Inspection' => 400],
            'areas' => ['Matina Crossing', 'Buhangin Proper', 'Talomo Proper', 'Catalunan Grande', 'Ma-a'],
        ],
        'spark' => [
            'email' => 'paolo.garcia@demo.com', 'first_name' => 'Paolo', 'last_name' => 'Garcia', 'phone' => '09181230002',
            'business_name' => 'Bright Spark Electrical', 'barangay' => 'Agdao Proper', 'address' => '3 Lapu-Lapu St', 'years' => 6,
            'bio' => 'Outlets, switches, lights and ceiling fans installed and repaired safely.',
            'introduction' => 'Licensed electrician serving Agdao, Buhangin and nearby barangays.',
            'services' => ['Outlet Repair' => 350, 'Switch Replacement' => 300, 'Lighting Installation' => 500,
                'Ceiling Fan Installation' => 900, 'Wiring Inspection' => 800],
            'areas' => ['Agdao Proper', 'Buhangin Proper', 'Matina Crossing', 'Sasa', 'Panacan'],
        ],
        'tidy' => [
            'email' => 'grace.villanueva@demo.com', 'first_name' => 'Grace', 'last_name' => 'Villanueva', 'phone' => '09181230003',
            'business_name' => 'Tidy Home Cleaning', 'barangay' => 'Talomo Proper', 'address' => '56 Ulas Rd', 'years' => 5,
            'bio' => 'House cleaning by a team of two: general, deep, kitchen, bathroom and windows. We bring our own supplies.',
            'introduction' => 'Small family team, careful with your things.',
            'services' => ['General Cleaning' => 1000, 'Deep Cleaning' => 2800, 'Kitchen Cleaning' => 700,
                'Bathroom Cleaning' => 500, 'Window Cleaning' => 450],
            'areas' => ['Talomo Proper', 'Buhangin Proper', 'Sasa', 'Matina Crossing', 'Bago Aplaya'],
        ],
        'agua' => [
            'email' => 'jun.navarro@demo.com', 'first_name' => 'Jun', 'last_name' => 'Navarro', 'phone' => '09181230004',
            'business_name' => 'AguaFix Plumbing', 'barangay' => 'Toril Proper', 'address' => '9 Saavedra St', 'years' => 12,
            'bio' => 'Faucets, toilets, drains and sinks fixed or installed. Clear prices before any work starts.',
            'introduction' => 'Plumber for twelve years, based in Toril.',
            'services' => ['Faucet Repair' => 450, 'Toilet Repair' => 600, 'Drain Cleaning' => 900, 'Sink Installation' => 850],
            'areas' => ['Toril Proper', 'Buhangin Proper', 'Mintal', 'Catalunan Grande', 'Bago Aplaya'],
        ],
    ];

    /** Santos Home Services (provider@demo.com) also serves the new residents' barangays. */
    private const SANTOS_EXTRA_AREAS = ['Matina Crossing', 'Toril Proper', 'Sasa'];

    /** The services its demo bookings use, as DemoUserSeeder sets them (added back if removed since). */
    private const SANTOS_SERVICES = ['Window Cleaning' => 370, 'Faucet Repair' => 320, 'Outlet Repair' => 300];

    private const SAMPLE_ID = ['provider-ids/demo-sample-id-front.jpg', 'provider-ids/demo-sample-id-back.jpg'];

    private const SAMPLE_SELFIE = 'provider-selfies/demo-sample-selfie.jpg';

    /** @var array<string, User> */
    private array $residents = [];

    /** @var array<string, ProviderProfile> */
    private array $providers = [];

    private User $admin;

    private CarbonImmutable $start;

    private int $reference = 0;

    /** @var list<string> work photos written so far, removed again if seeding fails */
    private array $photos = [];

    public function run(PaymentService $payments, BookingCompletion $completion, ProviderRequests $requests): void
    {
        if (app()->environment('production')) {
            $this->command?->error('Demo data is not added in production.');

            return;
        }
        if (User::where('email', self::MARKER_EMAIL)->exists()) {
            $this->command?->warn('The demo data is already in this database. To start over: php artisan migrate:fresh --seed');

            return;
        }
        if (! User::where('email', 'provider@demo.com')->exists()) {
            $this->call(DatabaseSeeder::class); // barangays, catalog and the three demo accounts come first
        }

        // Building the demo sends the usual notifications. Their emails must go nowhere: the demo addresses aren't
        // real (demo.com is someone else's domain), and a real admin shouldn't get mail about made-up bookings.
        config(['queue.default' => 'sync', 'mail.default' => 'array']);

        $this->start = CarbonImmutable::now();
        try {
            DB::transaction(function () use ($payments, $completion, $requests) {
                $this->admin = User::where('email', 'admin@demo.com')->firstOrFail();
                $this->at($this->start->subDays(60), function () {
                    $this->makeResidents();
                    $this->makeProviders();
                });
                $this->makeBookings($payments, $completion);
                $this->at($this->start->subHours(20), fn () => $requests->askForName($this->providers['spark'],
                    'Bright Spark Electrical Services', 'We added a second electrician and want the name to say we are a full service.'));
                $this->makePendingApplication();
                $this->finish();
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($this->photos);
            throw $e;
        } finally {
            $this->at(null);
        }

        $this->command?->info(sprintf('Demo data added: 4 more providers, 3 more residents and %d bookings with chats and reviews. '
            .'Every account\'s password is demo123 (new emails: see the README).', Booking::count()));
    }

    // ---------------------------------------------------------------- people

    private function makeResidents(): void
    {
        foreach (self::RESIDENTS as $key => $data) {
            if ($key === 'juan') {
                $this->residents[$key] = User::where('email', $data['email'])->firstOrFail();

                continue;
            }
            $user = $this->user($data, 'resident');
            $user->residentProfile()->create([
                'barangay_id' => $this->barangay($data['barangay']),
                'house_no' => $data['house_no'],
                'street' => $data['street'],
                'city' => 'Davao City',
                'province' => 'Davao del Sur',
                'postal_code' => '8000',
            ]);
            $this->residents[$key] = $user;
        }
    }

    private function makeProviders(): void
    {
        $santos = ProviderProfile::whereHas('user', fn ($q) => $q->where('email', 'provider@demo.com'))->firstOrFail();
        $santos->serviceAreas()->syncWithoutDetaching(array_map(fn ($name) => $this->barangay($name), self::SANTOS_EXTRA_AREAS));
        foreach (self::SANTOS_SERVICES as $name => $price) {
            $santos->providerServices()->firstOrCreate(['service_id' => $this->service($name)], ['price' => $price, 'is_available' => true]);
        }
        $this->workingHours($santos);
        $this->providers['santos'] = $santos;

        foreach (self::PROVIDERS as $key => $data) {
            $provider = $this->user($data, 'provider')->providerProfile()->create([
                'business_name' => $data['business_name'],
                'business_phone' => $data['phone'],
                'barangay_id' => $this->barangay($data['barangay']),
                'address' => $data['address'],
                'postal_code' => '8000',
                'bio' => $data['bio'],
                'introduction' => $data['introduction'],
                'experience_years' => $data['years'],
                'is_verified' => true,
                'verification_status' => 'approved',
            ]);
            foreach ($data['services'] as $name => $price) {
                $provider->providerServices()->create(['service_id' => $this->service($name), 'price' => $price, 'is_available' => true]);
            }
            $provider->serviceAreas()->attach(array_map(fn ($name) => $this->barangay($name), $data['areas']));
            $this->workingHours($provider);
            $this->documents($provider, approved: true);
            $provider->applications()->create([
                'application_status' => 'approved',
                'submitted_at' => now()->subDays(2),
                'reviewed_by' => $this->admin->id,
                'reviewed_at' => now(),
                'remarks' => 'Demo account',
            ]);
            $this->providers[$key] = $provider;
        }
    }

    /** A registration waiting for an admin's review, like one sent from the provider sign-up form. */
    private function makePendingApplication(): void
    {
        $this->at($this->start->subHours(5), function () {
            $provider = $this->user([
                'email' => 'lito.ramos@demo.com', 'first_name' => 'Lito', 'last_name' => 'Ramos', 'phone' => '09181230005',
            ], 'provider')->providerProfile()->create([
                'business_name' => 'Ramos Handyman Services',
                'business_phone' => '09181230005',
                'barangay_id' => $this->barangay('Communal'),
                'address' => '40 Mahogany St',
                'postal_code' => '8000',
                'bio' => 'Small repairs around the house: outlets, faucets and switches.',
                'introduction' => 'Handyman for four years, now registering my business.',
                'experience_years' => 4,
                'is_verified' => false,
                'verification_status' => 'pending',
                'id_check_consent_at' => now(), // agreed to the automatic ID check, as the sign-up form requires
            ]);
            foreach (['Outlet Repair' => 300, 'Faucet Repair' => 420, 'Switch Replacement' => 280] as $name => $price) {
                $provider->providerServices()->create(['service_id' => $this->service($name), 'price' => $price, 'is_available' => true]);
            }
            $provider->serviceAreas()->attach($this->barangay('Communal'));
            $this->documents($provider, approved: false);
            $provider->applications()->create(['application_status' => 'pending', 'submitted_at' => now()]);
            ProviderApplicationNotification::toAdmins($provider);
        });
    }

    private function user(array $data, string $role): User
    {
        $user = User::create([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'],
            'password' => 'demo123', // hashed by the User model's "hashed" cast
            'phone' => $data['phone'],
            'role' => $role,
            'status' => 'active',
            'email_notifications' => false, // made-up address: never email it
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    /** Monday to Saturday, 8 AM to 5 PM. */
    private function workingHours(ProviderProfile $provider): void
    {
        if ($provider->availability()->exists()) {
            return;
        }
        foreach (range(1, 6) as $day) {
            $provider->availability()->create(['day_of_week' => $day, 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'is_available' => true]);
        }
    }

    /** The shared sample ID and selfie (generated drawings, no real person), as DemoProviderDocumentsSeeder stores them. */
    private function documents(ProviderProfile $provider, bool $approved): void
    {
        $this->callSilent(DemoProviderDocumentsSeeder::class); // makes sure the sample files are on the disk
        $provider->governmentIds()->create([
            'id_type' => 'national-id',
            'front_image' => self::SAMPLE_ID[0],
            'back_image' => self::SAMPLE_ID[1],
            'review_status' => $approved ? 'approved' : 'pending',
        ]);
        $provider->faceVerifications()->create($approved
            ? ['selfie_image' => self::SAMPLE_SELFIE, 'verification_result' => 'passed', 'verified_at' => now(),
                'admin_review_notes' => 'Demo account: sample files, not a real person.']
            : ['selfie_image' => self::SAMPLE_SELFIE, 'verification_result' => 'pending']);
    }

    // ---------------------------------------------------------------- bookings

    private function makeBookings(PaymentService $payments, BookingCompletion $completion): void
    {
        // Juan (resident@demo.com): one of everything.
        $b = $this->book('juan', 'santos', 'Window Cleaning', -20, '09:00', 'cash', bookedAt: $this->day(-23, '19:10'),
            notes: 'Second-floor windows too, please. There is a ladder at home.');
        $this->accept($b, $this->day(-23, '20:05'));
        $this->chat($b, [
            ['provider', 'Hi! We will bring our own squeegees. Is the gate open at 9?', $this->day(-21, '17:30')],
            ['resident', 'Yes, just ring the bell. Thank you!', $this->day(-21, '18:02')],
        ]);
        $this->start($b, $this->day(-20, '09:05'));
        $this->cash($payments, $b, $this->day(-20, '09:10'));
        $this->done($b, $this->day(-20, '10:20'));
        $this->confirm($completion, $b, $this->day(-20, '13:00'));
        $this->review($b, 5, 'Very neat work and they were on time. The windows have never been this clean.', $this->day(-20, '13:05'),
            reply: 'Thank you, Juan! See you on the next cleaning.', repliedAt: $this->day(-19, '08:15'));

        $b = $this->book('juan', 'reyes', 'Split-Type Cleaning', -12, '13:00', 'gcash', quantity: 2, bookedAt: $this->day(-15, '08:30'),
            notes: 'Two split-type units, bedroom and living room.');
        $this->accept($b, $this->day(-15, '09:12'));
        $this->pay($payments, $b, $this->day(-14, '10:00'), verifiedAt: $this->day(-14, '15:40'));
        $this->start($b, $this->day(-12, '13:10'));
        $this->done($b, $this->day(-12, '15:30'));
        $this->confirm($completion, $b, $this->day(-12, '18:20'));
        $this->review($b, 4, 'Both units are much colder now. Came a bit late but told me ahead.', $this->day(-11, '09:00'));

        $b = $this->book('juan', 'tidy', 'Kitchen Cleaning', -8, '10:00', 'cash', bookedAt: $this->day(-11, '21:00'));
        $this->accept($b, $this->day(-11, '21:40'));
        $this->cancelByResident($b, $this->day(-10, '07:30'), 'Our relatives are visiting that week, so we will book again later.');

        $b = $this->book('juan', 'tidy', 'General Cleaning', -5, '08:00', 'cash', bookedAt: $this->day(-7, '12:00'),
            notes: 'Two-bedroom house. Please mind the dog, she is friendly.');
        $this->accept($b, $this->day(-7, '12:45'));
        $this->start($b, $this->day(-5, '08:05'));
        $this->cash($payments, $b, $this->day(-5, '08:10'));
        $this->done($b, $this->day(-5, '11:30'));
        $this->confirm($completion, $b, $this->day(-5, '16:00')); // not reviewed yet: Juan's to-do list asks for one

        $b = $this->book('juan', 'reyes', 'Basic Maintenance', -3, '15:00', 'cash', bookedAt: $this->day(-5, '10:00'));
        $this->decline($b, $this->day(-5, '11:30'), 'Sorry, we are fully booked that afternoon. Please try another day.');

        // Today: one job waiting for Juan's confirmation, one under way (with a new message).
        $doneAt = $this->start->subHours(2);
        $b = $this->book('juan', 'santos', 'Faucet Repair', 0, $this->manila($doneAt->subMinutes(80))->format('H:i'), 'cash', quantity: 2,
            bookedAt: $this->day(-2, '09:00'), date: $this->manila($doneAt->subMinutes(80)),
            notes: 'Kitchen and bathroom faucets are both dripping.');
        $this->accept($b, $this->day(-2, '09:40'));
        $this->start($b, $doneAt->subMinutes(75));
        $this->cash($payments, $b, $doneAt->subMinutes(70));
        $this->done($b, $doneAt);

        $startedAt = $this->start->subMinutes(40);
        $b = $this->book('juan', 'spark', 'Ceiling Fan Installation', 0, $this->manila($startedAt->subMinutes(10))->format('H:i'), 'cash',
            bookedAt: $this->day(-3, '14:00'), date: $this->manila($startedAt->subMinutes(10)),
            notes: 'The fan is already bought, it just needs to be mounted in the living room.');
        $this->accept($b, $this->day(-3, '15:20'));
        $this->start($b, $startedAt);
        $this->chat($b, [
            ['resident', 'The fan box is beside the door.', $startedAt->subMinutes(30)],
            ['provider', 'Thanks! Mounting it now. Do you want the light kit installed too?', $this->start->subMinutes(5), 'unread'],
        ]);

        // Coming up.
        $b = $this->book('juan', 'agua', 'Toilet Repair', 2, '09:00', 'gcash', bookedAt: $this->start->subDay());
        $this->accept($b, $this->start->subHours(18)); // accepted, not paid yet: Juan's to-do list asks for it

        $b = $this->book('juan', 'santos', 'Outlet Repair', 4, '14:00', 'gcash', quantity: 3, bookedAt: $this->start->subDays(2),
            notes: 'Three outlets in the bedroom are loose.');
        $this->accept($b, $this->start->subDays(2)->addHour());
        $this->pay($payments, $b, $this->start->subHours(6)); // sent, an admin still has to check it
        $this->chat($b, [
            ['resident', 'I sent the GCash payment. Is 2 PM still okay?', $this->start->subHours(6)],
            ['provider', 'Yes, 2 PM is fine. See you then!', $this->start->subHours(5)],
        ]);

        $this->book('juan', 'reyes', 'Window-Type Cleaning', 6, '10:00', 'cash', bookedAt: $this->start->subHours(3)); // waiting for an answer

        // Other residents.
        $b = $this->book('ana', 'santos', 'Window Cleaning', -15, '14:00', 'gcash', bookedAt: $this->day(-17, '09:00'));
        $this->accept($b, $this->day(-17, '10:30'));
        $this->pay($payments, $b, $this->day(-16, '11:00'), verifiedAt: $this->day(-16, '14:10'));
        $this->start($b, $this->day(-15, '14:05'));
        $this->done($b, $this->day(-15, '15:20'));
        $this->confirm($completion, $b, $this->day(-15, '18:00'));
        $this->review($b, 4, 'Good job overall. One window still had a few streaks.', $this->day(-14, '10:00'));

        $b = $this->book('ana', 'spark', 'Lighting Installation', -2, '10:00', 'cash', quantity: 4, bookedAt: $this->day(-4, '08:00'),
            notes: 'Four ceiling lights for the new extension.');
        $this->accept($b, $this->day(-4, '09:00'));
        $this->start($b, $this->day(-2, '10:10'));
        $this->done($b, $this->day(-2, '12:00'));
        $this->at($this->day(-1, '08:40'), fn () => $completion->report($b, $this->residents['ana'], 'unfinished',
            'Only three of the four lights were installed. The fourth one is still hanging from the wires.'));

        $b = $this->book('carlo', 'agua', 'Drain Cleaning', -9, '16:00', 'cash', bookedAt: $this->day(-10, '07:30'),
            notes: 'Kitchen sink drains very slowly.');
        $this->accept($b, $this->day(-10, '08:00'));
        $this->start($b, $this->day(-9, '16:00'));
        $this->cash($payments, $b, $this->day(-9, '16:05'));
        $this->done($b, $this->day(-9, '17:10'));
        $this->confirm($completion, $b, $this->day(-9, '19:30'));
        $this->review($b, 5, 'Fast and friendly. Explained what was blocking the drain.', $this->day(-9, '19:35'));

        $this->book('carlo', 'santos', 'Window Cleaning', 3, '08:30', 'gcash', bookedAt: $this->start->subHours(9),
            notes: 'Bungalow, all windows on the ground floor.');

        $b = $this->book('liza', 'tidy', 'Deep Cleaning', -25, '08:00', 'cash', bookedAt: $this->day(-28, '10:00'));
        $this->accept($b, $this->day(-28, '11:00'));
        $this->start($b, $this->day(-25, '08:20'));
        $this->cash($payments, $b, $this->day(-25, '08:25'));
        $this->done($b, $this->day(-25, '15:00'));
        $this->confirm($completion, $b, $this->day(-24, '09:00'));
        $this->review($b, 3, 'Clean enough, but it took much longer than they said.', $this->day(-24, '09:10'),
            reply: 'Sorry about the wait, Liza. We will plan the time better next visit.', repliedAt: $this->day(-23, '10:00'));

        $b = $this->book('liza', 'santos', 'Outlet Repair', -6, '11:00', 'cash', quantity: 2, bookedAt: $this->day(-8, '18:00'));
        $this->accept($b, $this->day(-8, '18:30'));
        $this->start($b, $this->day(-6, '11:00'));
        $this->cash($payments, $b, $this->day(-6, '11:05'));
        $this->done($b, $this->day(-6, '12:15'));
        $this->confirm($completion, $b, $this->day(-6, '14:00'));
        $this->review($b, 5, 'Fixed both outlets quickly and cleaned up after.', $this->day(-6, '14:05'));

        $b = $this->book('liza', 'santos', 'Faucet Repair', 1, '09:00', 'cash', bookedAt: $this->start->subDays(1)->subHours(2));
        $this->accept($b, $this->start->subDay());
        $this->chat($b, [
            ['resident', 'Our gate is the blue one beside the sari-sari store.', $this->start->subMinutes(50), 'unread'],
        ]);
    }

    /** A booking request as the booking form sends it: the price is fixed now, and the payment waits. */
    private function book(
        string $resident, string $provider, string $serviceName, int $days, string $time, string $method,
        CarbonImmutable $bookedAt, int $quantity = 1, ?string $notes = null, ?CarbonImmutable $date = null,
    ): Booking {
        $user = $this->residents[$resident];
        $profile = $user->residentProfile;
        $providerService = $this->providers[$provider]->providerServices()->with('service')
            ->whereHas('service', fn ($q) => $q->where('name', $serviceName))->firstOrFail();
        $service = $providerService->service;
        $quantity = $service->isPerUnit() ? $quantity : 1;

        return $this->at($bookedAt, function () use ($user, $profile, $providerService, $service, $quantity, $days, $time, $method, $notes, $date) {
            $fee = Setting::platformFee();
            $booking = Booking::create([
                'resident_id' => $profile->id,
                'provider_service_id' => $providerService->id,
                'barangay_id' => $profile->barangay_id,
                'booking_date' => ($date ?? $this->day($days, '00:00'))->toDateString(),
                'booking_time' => "{$time}:00",
                'duration_minutes' => $providerService->jobMinutes($quantity),
                'address' => $profile->address,
                'notes' => $notes,
                'platform_fee' => $fee,
                'quantity' => $quantity,
                'unit_price' => $providerService->price,
                'price_unit' => $service->isPerUnit() ? $service->price_unit : null,
                'quote_based' => $service->isQuoteBased(),
                'total_amount' => round((float) $providerService->price * $quantity + $fee, 2),
                'status' => Booking::STATUS_PENDING,
            ]);
            $booking->history()->create(['status' => Booking::STATUS_PENDING, 'changed_by' => $user->id]);
            $booking->payment()->create(['amount' => $booking->total_amount, 'payment_method' => $method, 'status' => Payment::PENDING]);
            BookingNotification::send($booking, BookingNotification::REQUESTED);

            return $booking;
        });
    }

    private function accept(Booking $booking, CarbonImmutable $when): void
    {
        $this->providerStep($booking, $when, Booking::STATUS_CONFIRMED, BookingNotification::ACCEPTED);
    }

    private function decline(Booking $booking, CarbonImmutable $when, string $reason): void
    {
        $this->at($when, function () use ($booking, $reason) {
            $booking->cancel_reason = $reason;
            $booking->changeStatus(Booking::STATUS_DECLINED, $this->providerUser($booking), $reason);
            app(PaymentService::class)->bookingClosed($booking);
            BookingNotification::send($booking->refresh(), BookingNotification::DECLINED, $reason);
        });
    }

    private function start(Booking $booking, CarbonImmutable $when): void
    {
        $this->providerStep($booking, $when, Booking::STATUS_IN_PROGRESS, BookingNotification::STARTED);
    }

    /** Marked as done with an "after" photo; the resident then has the usual hours to confirm. */
    private function done(Booking $booking, CarbonImmutable $when): void
    {
        $this->at($when, function () use ($booking) {
            $provider = $this->providerUser($booking);
            $path = "booking-images/demo-{$booking->id}-after.jpg"; // one file per booking: providers can delete their photos
            Storage::disk('local')->put($path, $this->workPhoto($booking));
            $this->photos[] = $path;
            $booking->images()->create(['uploaded_by' => $provider->id, 'image_path' => $path, 'stage' => 'after', 'caption' => 'Finished work']);

            $hours = Setting::confirmWithinHours();
            $booking->marked_done_at = now();
            $booking->auto_confirm_at = now()->addHours($hours);
            $booking->changeStatus(Booking::STATUS_FOR_CONFIRMATION, $provider, "Marked as done. The resident has {$hours} hours to confirm it.");
            BookingNotification::send($booking->refresh(), BookingNotification::COMPLETED);
        });
    }

    private function providerStep(Booking $booking, CarbonImmutable $when, string $status, string $event): void
    {
        $this->at($when, function () use ($booking, $status, $event) {
            $booking->changeStatus($status, $this->providerUser($booking));
            BookingNotification::send($booking->refresh(), $event);
        });
    }

    private function confirm(BookingCompletion $completion, Booking $booking, CarbonImmutable $when): void
    {
        $this->at($when, fn () => $completion->confirm($booking, $booking->resident->user));
    }

    private function cancelByResident(Booking $booking, CarbonImmutable $when, string $reason): void
    {
        $this->at($when, function () use ($booking, $reason) {
            $booking->cancel_reason = $reason;
            $booking->cancelled_by = 'resident';
            $booking->late_cancellation = $booking->isLateToCancel();
            $booking->changeStatus(Booking::STATUS_CANCELLED, $booking->resident->user, $reason);
            app(PaymentService::class)->bookingClosed($booking);
            BookingNotification::send($booking->refresh(), BookingNotification::CANCELLED_BY_RESIDENT, $reason);
        });
    }

    private function cash(PaymentService $payments, Booking $booking, CarbonImmutable $when): void
    {
        $this->at($when, fn () => $payments->confirmCash($booking->refresh(), $this->providerUser($booking)));
    }

    /** GCash sent with a made-up reference number; checked by the admin if $verifiedAt is given. */
    private function pay(PaymentService $payments, Booking $booking, CarbonImmutable $when, ?CarbonImmutable $verifiedAt = null): void
    {
        $reference = sprintf('DEMO%09d', ++$this->reference);
        $payment = $this->at($when, fn () => $payments->submitReference($booking->refresh(), $reference));
        if ($verifiedAt) {
            $this->at($verifiedAt, fn () => $payments->verify($payment, $this->admin));
        }
    }

    private function review(Booking $booking, int $rating, string $text, CarbonImmutable $when, ?string $reply = null, ?CarbonImmutable $repliedAt = null): void
    {
        $review = $this->at($when, function () use ($booking, $rating, $text) {
            $review = Review::create(['booking_id' => $booking->id, 'resident_id' => $booking->resident_id, 'rating' => $rating, 'review' => $text]);
            $this->providerUser($booking)->notify(new ReviewNotification($review));

            return $review;
        });
        if ($reply) {
            $this->at($repliedAt, function () use ($review, $reply, $booking) {
                $review->update(['reply' => $reply, 'replied_at' => now()]);
                $booking->resident->user->notify(new ReviewReplyNotification($review));
            });
        }
    }

    /** @param list<array{0: 'resident'|'provider', 1: string, 2: CarbonImmutable, 3?: 'unread'}> $messages */
    private function chat(Booking $booking, array $messages): void
    {
        $resident = $booking->resident->user;
        $provider = $this->providerUser($booking);
        foreach ($messages as $m) {
            [$from, $to] = $m[0] === 'resident' ? [$resident, $provider] : [$provider, $resident];
            $this->at($m[2], function () use ($booking, $from, $to, $m) {
                $unread = ($m[3] ?? null) === 'unread';
                $message = Message::create(['booking_id' => $booking->id, 'sender_id' => $from->id, 'body' => $m[1],
                    'read_at' => $unread ? null : now()->addMinutes(3)]);
                MessageNotification::send($booking, $message, $from, $to);
                if (! $unread) {
                    MessageNotification::markReadFor($to, $booking->id);
                }
            });
        }
    }

    // ---------------------------------------------------------------- helpers

    /** Old notifications read, as they would be after a few days of use. */
    private function finish(): void
    {
        DB::table('notifications')->whereNull('read_at')->where('created_at', '<', $this->start->subDays(2))
            ->update(['read_at' => $this->start->subDays(2)]);
        foreach ($this->providers as $provider) {
            $provider->refreshRating();
        }
    }

    /** Runs $fn with the app's clock at $when (or puts the clock back with null). */
    private function at(?CarbonImmutable $when, ?callable $fn = null): mixed
    {
        Carbon::setTestNow($when);
        CarbonImmutable::setTestNow($when);
        if (! $fn) {
            return null;
        }
        try {
            return $fn();
        } finally {
            Carbon::setTestNow(null);
            CarbonImmutable::setTestNow(null);
        }
    }

    /** $days from today at $time, Davao City time. */
    private function day(int $days, string $time): CarbonImmutable
    {
        return $this->manila($this->start)->startOfDay()->addDays($days)->setTimeFromTimeString($time);
    }

    private function manila(CarbonImmutable $moment): CarbonImmutable
    {
        return $moment->setTimezone(Booking::TIMEZONE);
    }

    private function providerUser(Booking $booking): User
    {
        return $booking->providerService->provider->user;
    }

    private function barangay(string $name): int
    {
        return Barangay::where('name', $name)->valueOrFail('id');
    }

    private function service(string $name): int
    {
        return Service::where('name', $name)->valueOrFail('id');
    }

    /** A plain drawn picture stamped as sample data, so every finished job has its "after" photo. */
    private function workPhoto(Booking $booking): string
    {
        $name = $booking->providerService->service->name;
        $small = imagecreatetruecolor(400, 300);
        $tints = ['plumbing' => [56, 132, 196], 'electrical' => [222, 160, 40], 'house-cleaning' => [64, 160, 120], 'aircon-cleaning' => [90, 150, 210]];
        [$r, $g, $b] = $tints[$booking->providerService->service->category->slug ?? ''] ?? [120, 130, 150];
        for ($y = 0; $y < 300; $y++) { // soft vertical shade
            $shade = 1 - $y / 600;
            $mix = fn (int $base, int $tint) => min(255, (int) ($base * $shade + $tint * 0.04));
            imageline($small, 0, $y, 399, $y, imagecolorallocate($small, $mix(240, $r), $mix(244, $g), $mix(248, $b)));
        }
        $accent = imagecolorallocate($small, $r, $g, $b);
        $white = imagecolorallocate($small, 255, 255, 255);
        $ink = imagecolorallocate($small, 30, 41, 59);
        imagefilledrectangle($small, 40, 60, 360, 200, $accent);
        imagefilledrectangle($small, 56, 76, 344, 184, $white);
        imagefilledellipse($small, 200, 130, 70, 70, $accent);
        imagefilledrectangle($small, 0, 236, 399, 299, $ink);
        imagestring($small, 5, 12, 244, 'SAMPLE WORK PHOTO - DEMO DATA', $white);
        imagestring($small, 3, 12, 268, mb_strimwidth($name.' / booking #'.$booking->id, 0, 60), $white);

        $photo = imagecreatetruecolor(1200, 900);
        imagecopyresampled($photo, $small, 0, 0, 0, 0, 1200, 900, 400, 300);
        ob_start();
        imagejpeg($photo, null, 82);

        return ob_get_clean();
    }
}
