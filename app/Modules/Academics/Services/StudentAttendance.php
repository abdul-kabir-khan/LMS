<?php

declare(strict_types=1);

namespace App\Modules\Academics\Services;

use App\Modules\Academics\Enums\AttendanceStatus;
use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Enums\SessionStatus;
use App\Modules\Academics\Models\AttendanceRecord;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Platform\Services\Settings;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Builder;

final class StudentAttendance
{
    /**
     * @param  list<int>  $ids
     * @return array<int,array<string,mixed>>
     */
    public function attendance(Batch $batch, array $ids): array
    {
        $threshold = app(Settings::class)->attendanceThresholdPercentFor($batch->branch_id);
        $records = AttendanceRecord::query()->where('branch_id', $batch->branch_id)->whereIn('enrollment_id', $ids)
            ->whereHas('session', fn ($q) => $q->where('batch_id', $batch->id)->where('status', SessionStatus::Held))
            ->get()->groupBy('enrollment_id');
        $summary = [];
        foreach ($ids as $id) {
            $summary[$id] = StudentAttendance::calculate($records->get($id, collect())->pluck('status'), $threshold);
        }

        return $summary;
    }

    /** @return array<int, array<string, mixed>> */
    public function overview(Student $student): array
    {
        $enrollments = $student->enrollments;
        if ($enrollments->isEmpty()) {
            return [];
        }
        $now = now($student->branch->timezone);
        $sessions = TimetableSession::query()
            ->whereIn('batch_id', $enrollments->pluck('batch_id'))
            ->where('status', SessionStatus::Scheduled)
            ->where(function (Builder $query) use ($now): void {
                $query->whereDate('date', '>', $now->toDateString())
                    ->orWhere(fn (Builder $q) => $q->whereDate('date', $now->toDateString())
                        ->where('starts_at', '>=', $now->format('H:i:s')));
            })->orderBy('date')->orderBy('starts_at')->get()->groupBy('batch_id');

        $records = AttendanceRecord::query()->where('branch_id', $student->branch_id)
            ->whereIn('enrollment_id', $enrollments->modelKeys())
            ->whereHas('session', fn (Builder $query) => $query->where('status', SessionStatus::Held))
            ->with('session')->get()->groupBy('enrollment_id');

        $threshold = app(Settings::class)->attendanceThresholdPercent();
        $summary = [];
        foreach ($enrollments as $enrollment) {
            $history = $records->get($enrollment->id, collect())
                ->sortByDesc(fn (AttendanceRecord $row): string => $row->session->date->toDateString().' '.$row->session->starts_at);
            $active = $enrollment->status === EnrollmentStatus::Active && $enrollment->batch?->status !== BatchStatus::Cancelled;
            $summary[$enrollment->id] = [
                'next' => $active ? $sessions->get($enrollment->batch_id)?->first() : null,
                'history' => $history,
                'threshold' => $threshold,
            ] + self::calculate($history->pluck('status'), $threshold);
        }

        return $summary;
    }

    /**
     * @param  iterable<AttendanceStatus>  $marks
     * @return array{attended:int,counted:int,percent:float|null,below:bool}
     */
    public static function calculate(iterable $marks, int $threshold): array
    {
        $attended = $counted = 0;
        foreach ($marks as $status) {
            if ($status === AttendanceStatus::Excused) {
                continue;
            }
            $counted++;
            if ($status === AttendanceStatus::Present || $status === AttendanceStatus::Late) {
                $attended++;
            }
        }

        return [
            'attended' => $attended, 'counted' => $counted,
            'percent' => $counted === 0 ? null : round(100 * $attended / $counted, 1),
            'below' => 100 * $attended < $threshold * $counted,
        ];
    }
}
