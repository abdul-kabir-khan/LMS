<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Models\Installment;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Students\Services\DocumentReminders;

final class OfficeSummary
{
    public function __construct(private Settings $settings, private DocumentReminders $reminders) {}

    /** @return array<string,int> */
    public function forUser(User $actor): array
    {
        abort_unless($actor->isActive() && $actor->can('reporting.report.view'), 403);
        $branches = Branch::query()->where('is_active', true);
        if (! $actor->isSuperAdmin()) {
            abort_if($actor->branch_id === null, 403);
            $branches->whereKey($actor->branch_id);
        }
        $branches = $branches->get();
        $totals = [];
        if ($actor->can('students.student.view')) {
            $batches = Batch::query()->whereIn('branch_id', $branches->modelKeys())
                ->whereIn('status', [BatchStatus::Active, BatchStatus::Planned])->where('capacity', '>', 0)
                ->withCount(['activeEnrollments', 'heldOffers'])->get();
            $totals = [
                'occupied' => $batches->sum('active_enrollments_count'),
                'capacity' => $batches->sum('capacity'),
                'held' => $batches->sum('held_offers_count'),
                'month' => 0,
            ];
        }
        foreach ($branches as $branch) {
            $today = today($branch->timezone);
            if (isset($totals['month'])) {
                $totals['month'] += Enrollment::query()->where('branch_id', $branch->id)
                    ->where('status', '!=', EnrollmentStatus::Cancelled)
                    ->where('enrolled_at', '>=', $today->copy()->startOfMonth()->toDateString())
                    ->where('enrolled_at', '<', $today->copy()->addDay()->toDateString())->count();
            }
            if ($actor->can('students.document.view')) {
                $totals['due'] = ($totals['due'] ?? 0) + $this->reminders->due($branch)->count();
            }
            if ($actor->can('finance.report.view')) {
                $cutoff = $today->copy()->subDays($this->settings->feeGraceDaysFor($branch->id));
                $totals['late_fees'] = ($totals['late_fees'] ?? 0) + Installment::query()
                    ->whereHas('invoice', fn ($q) => $q->where('branch_id', $branch->id)->where('status', InvoiceStatus::Issued))
                    ->whereColumn('paid_paisa', '<', 'amount_paisa')->where('due_date', '<', $cutoff->toDateString())
                    ->distinct()->count('invoice_id');
            }
        }

        return $totals;
    }
}
