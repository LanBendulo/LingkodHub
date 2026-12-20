<?php

use App\Mail\BrandedMail;
use App\Models\GovernmentId;
use App\Services\BookingSweeper;
use App\Services\IdChecks;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('bookings:sweep', function (BookingSweeper $sweeper) {
    $done = $sweeper->run();
    $this->info(sprintf(
        'Expired %d request(s), marked %d no-show(s), sent %d response reminder(s), %d upcoming reminder(s), %d overdue notice(s), confirmed %d job(s) automatically.',
        $done['expired'], $done['noShows'], $done['responseReminders'], $done['reminders'], $done['overdue'], $done['autoConfirmed'],
    ));
})->purpose('Expire unanswered requests, close jobs that never started, confirm finished jobs, and send booking reminders');

// Needs the scheduler running: `php artisan schedule:work` while developing, or a cron entry for `schedule:run` on a server.
Schedule::command('bookings:sweep')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('ids:check {--limit=10 : How many IDs to check in one run}', function (IdChecks $checks) {
    $ids = GovernmentId::query()->whereNull('checked_at')->where('review_status', 'pending')
        ->oldest('id')->limit(max(1, (int) $this->option('limit')))->get();
    foreach ($ids as $id) {
        $checks->check($id);
    }
    // File checks only: the AI check costs money, so it runs only when an admin presses Check with AI.
    $this->info(sprintf('Checked %d new ID(s) (file checks only).', $ids->count()));
})->purpose('Check the government IDs of new provider applications for signs of reuse or editing');

// New applications get their ID checked within a minute, so the result is ready when an admin opens them.
Schedule::command('ids:check')->everyMinute()->withoutOverlapping();

// Notification emails wait in the queue (the jobs table); this sends them within about a minute, so no separate
// queue worker is needed. A busy server can run `php artisan queue:work` as a service instead.
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')->everyMinute()->withoutOverlapping();

Artisan::command('mail:test {email : Where to send the test email}', function (string $email) {
    $mailer = (string) config('mail.default');
    try {
        Mail::to($email)->send(new BrandedMail(
            subjectLine: 'Test email from LingkodHub',
            heading: 'Your email settings work',
            lines: ['This is a test email from LingkodHub. If you can read it, the server can send emails.'],
            notes: ['Sent with the "'.$mailer.'" mailer from '.config('mail.from.address').'.'],
        ));
    } catch (\Throwable $e) {
        $this->error('Sending failed: '.$e->getMessage());
        $this->line('Check the MAIL_ settings in .env (see "Sending emails" in the README), then run: php artisan config:clear');

        return 1;
    }
    $this->info($mailer === 'log'
        ? 'Done. MAIL_MAILER is "log", so the email was written to storage/logs/laravel.log instead of being sent.'
        : "Sent to {$email} with the \"{$mailer}\" mailer. Check the inbox (and the spam folder).");

    return 0;
})->purpose('Send a test email, to check the MAIL_ settings in .env');

Artisan::command('email:confirm {email : The account\'s email}', function (string $email) {
    $user = \App\Models\User::where('email', strtolower(trim($email)))->first();
    if (! $user) {
        $this->error("No account uses {$email}.");

        return 1;
    }
    if ($user->hasVerifiedEmail()) {
        $this->info("{$user->email} was already confirmed.");

        return 0;
    }
    $user->markEmailAsVerified();
    $this->info("Confirmed {$user->email}.");

    return 0;
})->purpose('Mark an account\'s email as confirmed (for testing, or when someone cannot receive the email)');

// Logins expire after 30 days (config/sanctum.php); delete them a day after they expire.
Schedule::command('sanctum:prune-expired --hours=24')->daily();
