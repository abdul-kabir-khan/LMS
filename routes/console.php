<?php

declare(strict_types=1);

use App\Modules\Admissions\Jobs\ExpireOffers;
use App\Modules\Learning\Jobs\ProcessOutboxJob;
use App\Modules\Platform\Models\Outbox;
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

// ADR-008: domain writes leave outbox rows, but nothing drained them, so every
// Moodle action sat `pending` and the Integration Issues screen managed a queue
// no worker ever ran. One run a minute, with claimNext skipping rows another
// worker holds; the run itself stops after a bounded batch or its time budget.
//
// `withoutOverlapping` guards the dispatch and the job's own ShouldBeUnique
// lock guards the run, so a slow tick cannot stack the next one on top of it.
Schedule::job(new ProcessOutboxJob)
    ->everyMinute()
    ->withoutOverlapping(10)
    ->name('process outbox');

// Delivered and dismissed rows are kept for history and then pruned; without
// this the claim's scan grows with the product's whole lifetime (Outbox::prunable).
Schedule::command('model:prune', ['--model' => [Outbox::class]])
    ->daily()
    ->name('prune outbox');
