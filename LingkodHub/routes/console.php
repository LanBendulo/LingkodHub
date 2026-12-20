<?php

use App\Models\GovernmentId;
use App\Services\BookingSweeper;
use App\Services\IdChecks;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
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

// Logins expire after 30 days (config/sanctum.php); delete them a day after they expire.
Schedule::command('sanctum:prune-expired --hours=24')->daily();
