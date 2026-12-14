<?php

declare(strict_types=1);

use App\Modules\Admissions\Jobs\ExpireOffers;
use App\Modules\Finance\Services\FeeReminders;
use App\Modules\Finance\Services\RecoverGatewayPayments;
use App\Modules\Finance\Support\InstallmentAging;
use App\Modules\Finance\Support\LedgerReconciliation;
use App\Modules\Learning\Jobs\ProcessOutboxJob;
use App\Modules\Learning\Jobs\PullMoodleProgressJob;
use App\Modules\Learning\Services\LearningService;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Support\DeadJobReport;
use App\Modules\Platform\Support\SchedulerHeartbeat;
use App\Modules\Students\Services\DocumentReminders;
use App\Support\Money;
use Carbon\Carbon;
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

Artisan::command('finance:recover-payments {--dry-run}', function (RecoverGatewayPayments $recovery): int {
    $result = $recovery->run((bool) $this->option('dry-run'));
    $this->line(sprintf('%d eligible, %d queued, %d require review.', $result['eligible'], $result['queued'], $result['exhausted']));

    return $result['exhausted'] > 0 ? 1 : 0;
})->purpose('Requeue verified payment confirmations that stalled before processing.');

Schedule::command('finance:recover-payments')->everyFiveMinutes()->withoutOverlapping(15);

// The ageing report reads the installment schedule, not the invoice's final due
// date: an invoice due in three weeks can already be 45 days late on its first
// installment. Output is per bucket, and `--json` is for whatever prints it.
Artisan::command('finance:aging {--branch=} {--as-of=} {--json}', function (): int {
    $branch = $this->option('branch') !== null && $this->option('branch') !== ''
        ? (int) $this->option('branch')
        : null;

    $timezone = $branch === null ? config('app.timezone') : Branch::query()->findOrFail($branch)->timezone;
    $asOf = $this->option('as-of') ? Carbon::parse((string) $this->option('as-of'), $timezone) : now($timezone);
    $report = InstallmentAging::forBranch($branch, $asOf);

    if ($this->option('json')) {
        $this->line((string) json_encode([
            'as_of' => $asOf->toDateString(),
            'branch_id' => $branch,
            ...$report,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return 0;
    }

    $this->table(
        [__('finance.aging.bucket'), __('finance.aging.count'), __('finance.aging.amount')],
        array_map(fn (string $key): array => [
            __('finance.aging.'.$key),
            (string) $report['buckets'][$key]['count'],
            Money::fromPaisa($report['buckets'][$key]['amount_paisa'])->format(),
        ], array_keys(InstallmentAging::BUCKETS)),
    );

    $this->line(sprintf(
        '%d unpaid installment(s), %s outstanding as of %s.',
        $report['total']['count'],
        Money::fromPaisa($report['total']['amount_paisa'])->format(),
        $asOf->toDateString(),
    ));

    $this->line(__('reports.ledger_balance').' · '.Money::fromPaisa($report['ledger_balance'])->format());
    $this->line(__('reports.mismatches').' · '.$report['mismatches']);

    return 0;
})->purpose('Report outstanding fees by how many days late each installment is.');

// Each installment is reminded once (`reminded_at`), so a second run is silent
// rather than a duplicate email. `--dry-run` reports what would be sent.
Artisan::command('finance:remind {--days=7} {--as-of=} {--dry-run}', function (): int {
    $asOf = $this->option('as-of') !== null && $this->option('as-of') !== ''
        ? Carbon::parse((string) $this->option('as-of'))
        : now();

    $result = app(FeeReminders::class)->send(
        max(0, (int) $this->option('days')),
        (bool) $this->option('dry-run'),
        $asOf,
    );

    $this->line(sprintf(
        '%s %d reminder(s) for %d installment(s), %s outstanding.',
        $this->option('dry-run') ? 'Would send' : 'Sent',
        $result['students'],
        $result['installments'],
        Money::fromPaisa($result['amount_paisa'])->format(),
    ));

    if ($result['skipped'] > 0) {
        $this->warn(sprintf('%d installment(s) skipped: the student has no email address.', $result['skipped']));
    }

    return 0;
})->purpose('Email fee reminders for due and overdue installments, once per installment.');

// Phase 4 exit criterion: the ledger must reconcile to recorded payments minus
// approved refunds for any date range / branch. A non-zero variance means a
// payment was recorded without its ledger entry (or a refund was approved
// without posting the reversal) and is surfaced here instead of in audit.
Artisan::command('finance:reconcile {--branch=} {--from=} {--to=} {--json}', function (): int {
    $branchId = $this->option('branch') !== null && $this->option('branch') !== ''
        ? (string) $this->option('branch')
        : null;

    $from = $this->option('from') !== null && $this->option('from') !== ''
        ? Carbon::parse((string) $this->option('from'))
        : now()->startOfMonth();

    $to = $this->option('to') !== null && $this->option('to') !== ''
        ? Carbon::parse((string) $this->option('to'))
        : now();

    $report = LedgerReconciliation::reconcile($branchId, $from, $to);

    if ($this->option('json')) {
        $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $report['any_variance'] ? 1 : 0;
    }

    $this->table(
        ['Account', 'Ledger credit', 'Source credit', 'Credit var', 'Ledger debit', 'Source debit', 'Debit var'],
        array_map(fn (array $v): array => [
            $v['account'],
            Money::fromPaisa($v['ledger_credit_paisa'])->format(),
            Money::fromPaisa($v['source_credit_paisa'])->format(),
            Money::fromPaisa($v['credit_variance_paisa'])->format(),
            Money::fromPaisa($v['ledger_debit_paisa'])->format(),
            Money::fromPaisa($v['source_debit_paisa'])->format(),
            Money::fromPaisa($v['debit_variance_paisa'])->format(),
        ], $report['variances']),
    );

    if ($report['variances'] === []) {
        $this->info(sprintf(
            'Ledger reconciles for %s to %s%s.',
            $report['as_of'],
            $report['to'],
            $branchId !== null ? ' (branch '.$branchId.')' : '',
        ));
    } else {
        $this->warn(sprintf(
            '%d account(s) with variance for %s to %s%s.',
            count($report['variances']),
            $report['as_of'],
            $report['to'],
            $branchId !== null ? ' (branch '.$branchId.')' : '',
        ));
    }

    return $report['any_variance'] ? 1 : 0;
})->purpose('Reconcile ledger totals against payments/refunds and report any variance.');

Schedule::command('finance:reconcile')
    ->daily()
    ->name('reconcile ledger');

// Phase 5 (API_AND_INTEGRATION.md §3.5): Moodle reports only the current state,
// so the nightly pull stores one reading per enrolment per day — completion,
// activities, course grade and last access. A manual run refreshes today's row
// rather than adding a second one; it exits non-zero when any enrolment failed,
// so a Moodle outage is an alert instead of a quiet gap in the trend.
Artisan::command('learning:pull-progress {--branch=}', function (): int {
    $branch = $this->option('branch');

    $counts = (new PullMoodleProgressJob)->pull(
        $branch === null || $branch === '' ? null : (int) $branch,
    );

    $this->info(sprintf(
        'Progress pull: %d captured, %d skipped (no mapped course or Moodle user), %d failed.',
        $counts['captured'],
        $counts['skipped'],
        $counts['failed'],
    ));

    return $counts['failed'] > 0 ? 1 : 0;
})->purpose('Pull course completion, grades and last access from Moodle into daily snapshots.');

Schedule::command('learning:pull-progress')
    ->dailyAt('02:30')
    ->withoutOverlapping(60)
    ->name('pull moodle progress');

Artisan::command('students:expiry-reminders {--dry-run}', function (): void {
    $preview = (bool) $this->option('dry-run');
    $count = app(DocumentReminders::class)->run($preview);
    $this->info(($preview ? 'Eligible' : 'Queued').' document reminders: '.$count);
})->purpose('Notify verified student accounts of documents expiring within 30 days.');

Schedule::command('students:expiry-reminders')->dailyAt('04:00')->withoutOverlapping(60);

Artisan::command('learning:reconcile-access {--dry-run}', function (): void {
    $count = app(LearningService::class)->reconcileAccess((bool) $this->option('dry-run'));
    $this->info('Learning access changes: '.$count);
})->purpose('Queue suspension and reinstatement for confirmed Moodle courses.');

Schedule::command('learning:reconcile-access')->everyFifteenMinutes()->withoutOverlapping(30)
    ->when(fn () => filled(config('moodle.base_url')) && filled(config('moodle.token')));
