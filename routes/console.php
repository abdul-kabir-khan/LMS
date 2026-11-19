<?php

declare(strict_types=1);

use App\Modules\Admissions\Jobs\ExpireOffers;
use App\Modules\Platform\Support\SchedulerHeartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// `/health` cannot tell a live `schedule:work` process from one whose ticks no
// longer fire, so the loop leaves a timestamp each time it runs: a stale one
// degrades `/health` instead of the scheduler failing silently.
Schedule::call(fn () => SchedulerHeartbeat::record())
    ->everyMinute()
    ->name('scheduler heartbeat');

// FR-ADM-06: an unanswered offer releases its seat without anyone watching.
Schedule::job(new ExpireOffers)
    ->everyFiveMinutes()
    ->name('expire offers');
