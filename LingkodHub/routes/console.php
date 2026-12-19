<?php

use App\Services\BookingSweeper;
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

// Logins expire after 30 days (config/sanctum.php); delete them a day after they expire.
Schedule::command('sanctum:prune-expired --hours=24')->daily();
