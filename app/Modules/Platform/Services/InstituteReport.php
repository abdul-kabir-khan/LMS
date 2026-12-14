<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use App\Modules\Academics\Enums\SessionStatus;
use App\Modules\Academics\Models\AttendanceRecord;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Services\StudentAttendance;
use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Models\Application;
use App\Modules\Finance\Services\FinanceService;
use App\Modules\Learning\Models\LrnProgressSnapshot;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class InstituteReport
{
    /** @return list<string> */
    public static function available(User $actor): array
    {
        if (! $actor->isActive() || ! $actor->can('reporting.report.view')
            || (! $actor->isSuperAdmin() && ! $actor->branch_id)) {
            return [];
        }
        $types = [];
        if ($actor->can('admissions.application.view')) {
            $types[] = 'admissions';
        }
        if ($actor->can('students.student.view')) {
            $types[] = 'enrollments';
            if ($actor->can('academics.attendance.view')) {
                $types[] = 'attendance';
                $types[] = 'progress';
            }
        }

        if ($actor->can('finance.report.view')) {
            $types[] = 'finance';
            $types[] = 'aging';
        }

        return $types;
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function filters(User $actor, array $input): array
    {
        $types = self::available($actor);
        abort_unless($types && in_array($input['type'] ?? $types[0], $types, true), 403);
        $branches = Branch::query()->where('is_active', true)
            ->when(! $actor->isSuperAdmin(), fn ($q) => $q->whereKey($actor->branch_id))->orderBy('name')->get();
        $data = Validator::make($input, [
            'branch' => 'sometimes|required|integer|min:1',
            'course' => 'nullable|integer|min:1',
            'batch' => 'nullable|integer|min:1',
            'from' => 'sometimes|required|date_format:Y-m-d|required_with:to',
            'to' => 'sometimes|required|date_format:Y-m-d|after_or_equal:from',
            'type' => ['sometimes', 'required', Rule::in($types)],
        ])->validate();
        $branch = $branches->find($data['branch'] ?? $branches->first()?->id);
        abort_if($branch === null, 404);
        $courses = Course::query()->where('branch_id', $branch->id)->orderBy('name')->get();
        $batches = Batch::query()->where('branch_id', $branch->id)
            ->whereIn('course_id', $courses->modelKeys())->orderBy('code')->get();
        $today = today($branch->timezone);
        $type = $data['type'] ?? $types[0];
        if ($type === 'aging') {
            $data['from'] = $data['to'] = $today->toDateString();
        }
        $from = $data['from'] ?? $today->copy()->startOfMonth()->toDateString();
        $to = $data['to'] ?? $today->toDateString();
        abort_if($from > $to, 422);
        $course = $type === 'finance' ? 0 : (int) ($data['course'] ?? 0);
        $batch = in_array($type, ['admissions', 'finance'], true) ? 0 : (int) ($data['batch'] ?? 0);
        abort_if($course && ! $courses->find($course), 404);
        abort_if($batch && ! $batches->find($batch), 404);
        $params = array_filter(['branch' => $branch->id, 'type' => $type, 'from' => $from, 'to' => $to, 'course' => $course, 'batch' => $batch]);

        return compact('branch', 'branches', 'type', 'types', 'from', 'to', 'course', 'courses', 'batch', 'batches', 'params');
    }

    /**
     * @param  array<string,mixed>  $filters
     * @return array<string,int>
     */
    public function stages(array $filters): array
    {
        $branch = $filters['branch'];
        $counts = Application::query()->where('branch_id', $branch->id)
            ->when($filters['course'], fn ($q, $id) => $q->where('course_id', $id))
            ->where('created_at', '>=', Carbon::parse($filters['from'], $branch->timezone)->utc())
            ->where('created_at', '<', Carbon::parse($filters['to'], $branch->timezone)->addDay()->utc())
            ->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->pluck('total', 'status');
        $stages = [];
        foreach (ApplicationStatus::cases() as $stage) {
            $stages[$stage->getLabel()] = (int) $counts->get($stage->value, 0);
        }

        return $stages;
    }

    /**
     * @param  array<string,mixed>  $filters
     * @return Builder<Enrollment>
     */
    public function enrollments(array $filters): Builder
    {
        $branch = $filters['branch']->id;

        return Enrollment::query()->where('branch_id', $branch)
            ->whereHas('student', fn ($q) => $q->where('branch_id', $branch))
            ->whereHas('batch', fn ($q) => $q->where('branch_id', $branch)
                ->whereHas('course', fn ($course) => $course->where('branch_id', $branch))
                ->when($filters['course'], fn ($batch, $id) => $batch->where('course_id', $id)))
            ->when($filters['batch'], fn ($q, $id) => $q->where('batch_id', $id))
            ->when($filters['type'] === 'enrollments', fn ($q) => $q->where('enrolled_at', '>=', $filters['from']))
            ->where('enrolled_at', '<', Carbon::parse($filters['to'])->addDay()->toDateString())
            ->with(['batch.course', 'batch.instructor', 'student'])->orderBy('id');
    }

    /**
     * @param  array<string,mixed>  $filters
     * @return list<list<string|int>>
     */
    public function finance(array $filters): array
    {
        if ($filters['type'] === 'aging') {
            $aging = app(FinanceService::class)->outstandingReport(
                $filters['branch']->id, today($filters['branch']->timezone), $filters['course'] ?: null, $filters['batch'] ?: null,
            );
            $rows = [];
            foreach ($aging['buckets'] as $bucket => $data) {
                $rows[] = [__('reports.bucket_'.$bucket), $data['count'], $data['amount_paisa']];
            }
            $rows[] = [__('reports.outstanding'), $aging['total']['count'], $aging['total']['amount_paisa']];
            $rows[] = [__('reports.ledger_balance'), '', $aging['ledger_balance']];
            $rows[] = [__('reports.difference'), '', $aging['total']['amount_paisa'] - $aging['ledger_balance']];
            $rows[] = [__('reports.mismatches'), $aging['mismatches'], ''];

            return $rows;
        }

        $report = app(FinanceService::class)->ledgerReport(
            Carbon::parse($filters['from']), Carbon::parse($filters['to']), $filters['branch']->id,
        );
        $rows = [];
        foreach (['collections', 'refunds', 'net_revenue'] as $label) {
            $rows[] = [__('reports.'.$label), '', '', $report[$label]];
        }
        foreach ($report['accounts'] as $name => $totals) {
            $rows[] = [$name, $totals['debit'], $totals['credit'], ''];
        }

        return $rows;
    }

    /** @return list<string> */
    public function headers(string $type): array
    {
        if ($type === 'aging') {
            return [__('reports.lateness'), __('reports.items'), __('reports.amount')];
        }
        if ($type === 'finance') {
            return [__('reports.account'), __('reports.debit'), __('reports.credit'), __('reports.amount')];
        }
        $extra = match ($type) {
            'attendance' => ['instructor', 'attended', 'counted', 'percent'],
            'progress' => ['captured', 'completion', 'last_access'],
            default => ['date', 'status'],
        };

        return array_map(fn (string $key) => __('reports.'.$key), ['number', 'name', 'course', 'batch', ...$extra]);
    }

    /**
     * @param  Collection<int,Enrollment>  $entries
     * @param  array<string,mixed>  $filters
     * @return list<list<string|int>>
     */
    public function rows(Collection $entries, array $filters): array
    {
        $branch = $filters['branch'];
        $type = $filters['type'];
        $ids = $entries->pluck('id');
        $until = Carbon::parse($filters['to'])->addDay()->toDateString();
        $threshold = app(Settings::class)->attendanceThresholdPercentFor($branch->id);
        $marks = $progress = collect();
        if ($type === 'attendance') {
            $marks = AttendanceRecord::query()->where('branch_id', $branch->id)->whereIn('enrollment_id', $ids)
                ->whereHas('session', fn ($q) => $q->where('status', SessionStatus::Held)
                    ->where('date', '>=', $filters['from'])->where('date', '<', $until))
                ->get()->groupBy('enrollment_id');
        } elseif ($type === 'progress') {
            $latest = LrnProgressSnapshot::query()->selectRaw('enrollment_id, max(captured_at) as latest')
                ->whereIn('enrollment_id', $ids)->where('captured_at', '>=', $filters['from'])->where('captured_at', '<', $until)
                ->groupBy('enrollment_id');
            $progress = LrnProgressSnapshot::query()->joinSub($latest, 'p', fn ($join) => $join
                ->on('p.enrollment_id', '=', 'lrn_progress_snapshots.enrollment_id')->on('p.latest', '=', 'lrn_progress_snapshots.captured_at'))
                ->select('lrn_progress_snapshots.*')->get()->keyBy('enrollment_id');
        }
        $rows = [];
        foreach ($entries as $entry) {
            $batch = $entry->batch;
            $row = [$entry->student->student_no, $entry->student->fullName(), $batch->course->name, $batch->code];
            if ($type === 'attendance') {
                $stats = StudentAttendance::calculate($marks->get($entry->id, collect())->pluck('status'), $threshold);
                $instructor = $batch->instructor;
                $extra = [$instructor && $instructor->branch_id === $branch->id ? $instructor->name : '—',
                    $stats['attended'], $stats['counted'], $stats['percent'] === null ? '—' : $stats['percent'].'%'];
            } elseif ($type === 'progress') {
                $snapshot = $progress->get($entry->id);
                $extra = [$snapshot?->captured_at->toDateString() ?? '—',
                    $snapshot?->completion_percent === null ? '—' : $snapshot->completion_percent.'%',
                    $snapshot?->last_access_at?->copy()->setTimezone($branch->timezone)->format('Y-m-d H:i') ?? '—'];
            } else {
                $extra = [$entry->enrolled_at->toDateString(), $entry->status->getLabel()];
            }
            $rows[] = [...$row, ...$extra];
        }

        return $rows;
    }
}
