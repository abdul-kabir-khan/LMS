<?php

declare(strict_types=1);

use App\Modules\Admissions\Jobs\ExpireOffers;
use App\Modules\Admissions\Jobs\PurgeRejectedApplicants;
use App\Modules\Learning\Jobs\ProcessOutboxJob;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Support\DeadJobReport;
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

// ADR-008: the Integration Issues screen is pull-only, so a branch could
// accumulate dead Moodle jobs with nobody noticing. This reports the dead count,
// oldest dead age and highest attempt count per branch, and exits non-zero when
// a branch is over the threshold — so the scheduler's failure is an alert rather
// than a line nobody reads.
Artisan::command('outbox:dead-report {--json}', function (): int {
    $report = DeadJobReport::fromConfig();
    $buckets = $report->buckets();

    if ($this->option('json')) {
        $this->line((string) json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    } elseif ($buckets === []) {
        $this->info('No dead outbox rows.');
    } else {
        $this->table(
            ['Branch', 'Dead', 'Max attempts', 'Oldest dead', 'Breached'],
            array_map(fn (array $bucket): array => [
                $bucket['branch'],
                $bucket['count'],
                $bucket['max_attempts'],
                DeadJobReport::humanAge($bucket['oldest_age_seconds']),
                $bucket['breached'] ? 'yes' : 'no',
            ], $buckets),
        );

        $this->line(sprintf(
            '%d dead row(s) across %d branch bucket(s).',
            $report->total(),
            count($buckets),
        ));
    }

    return $report->isBreached() ? 1 : 0;
})->purpose('Report dead outbox rows per branch; exits non-zero when a threshold is breached.');

// Hourly, not every minute: the drain's retry ladder takes hours, so a dead row
// is a state to report, not a transient to page on. The command's non-zero exit
// is the alert.
Schedule::command('outbox:dead-report')
    ->hourly()
    ->name('report dead outbox rows');

// Delivered and dismissed rows are kept for history and then pruned; without
// this the claim's scan grows with the product's whole lifetime (Outbox::prunable).
Schedule::command('model:prune', ['--model' => [Outbox::class]])
    ->daily()
    ->name('prune outbox');

// PHASE 8: Retention and purge jobs (follow-up 12)
// Purge rejected applicant data after 2 years per DATA_MODEL.md §2
Schedule::job(new PurgeRejectedApplicants)
    ->daily()
    ->name('purge rejected applicants');
