<?php

declare(strict_types=1);

namespace App\Modules\Academics\Services;

use App\Modules\Academics\Enums\AttendanceStatus;
use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\SessionStatus;
use App\Modules\Academics\Models\AttendanceRecord;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\AuditLogger;
use App\Modules\Students\Enums\StudentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AttendanceRegister
{
    /** @return Builder<TimetableSession> */
    public function visibleTo(User $actor): Builder
    {
        abort_unless($actor->isActive() && $actor->can('academics.attendance.mark'), 403);

        return TimetableSession::query()
            ->where('status', '!=', SessionStatus::Cancelled)
            ->whereHas('batch', function (Builder $query) use ($actor): void {
                $query->where('status', '!=', BatchStatus::Cancelled)
                    ->whereHas('branch', fn (Builder $branch) => $branch->where('is_active', true));
                if (! $actor->isSuperAdmin()) {
                    $query->where('branch_id', $actor->branch_id);
                    if (! $actor->hasAnyRole(['branch_admin', 'course_coordinator'])) {
                        $query->where('instructor_id', $actor->id);
                    }
                }
            })
            ->with(['batch.course', 'batch.branch']);
    }

    /** @return array<string, mixed> */
    public function roster(User $actor, TimetableSession $session, bool $lock = false): array
    {
        if ($lock) {
            Batch::query()->lockForUpdate()->findOrFail($session->batch_id);
        }
        $query = $this->visibleTo($actor)->where('batch_id', $session->batch_id);
        $session = ($lock ? $query->lockForUpdate() : $query)->findOrFail($session->id);
        $batch = $session->batch;
        $records = AttendanceRecord::query()->where('session_id', $session->id)
            ->where('branch_id', $batch->branch_id)->orderBy('enrollment_id')->get()->keyBy('enrollment_id');

        // Once taken, the register belongs to that day's roster even after withdrawals.
        $roster = $batch->enrollments()->where('branch_id', $batch->branch_id)
            ->whereHas('student', function (Builder $q) use ($batch, $records): void {
                $q->where('branch_id', $batch->branch_id);
                if ($records->isEmpty()) {
                    $q->where('status', StudentStatus::Active);
                }
            })->with('student')->orderBy('id');
        if ($records->isEmpty()) {
            $roster->where('status', 'active')->whereDate('enrolled_at', '<=', $session->date);
        } else {
            $roster->whereKey($records->keys()->all());
        }
        $enrollments = ($lock ? $roster->lockForUpdate() : $roster)->get();
        $scans = DB::table('session_check_ins')->where('session_id', $session->id)
            ->whereIn('enrollment_id', $enrollments->modelKeys())->orderBy('id')->pluck('enrollment_id')->all();
        $version = hash('sha256', json_encode([
            $scans, $session->id, $session->date->toDateString(), $session->starts_at, $session->status,
            $enrollments->modelKeys(), $records->pluck('revision', 'enrollment_id'),
        ], JSON_THROW_ON_ERROR));

        return [
            'session' => $session,
            'enrollments' => $enrollments,
            'records' => $records,
            'scans' => $scans,
            'version' => $version,
            'started' => now($batch->branch->timezone)->format('Y-m-d H:i:s') >= $session->date->toDateString().' '.$session->starts_at,
        ];
    }

    /** @param array<int, string> $marks */
    public function save(User $actor, TimetableSession $session, array $marks, string $version): void
    {
        DB::transaction(function () use ($actor, $session, $marks, $version): void {
            $data = $this->roster($actor, $session, true);
            if (! $data['started'] || ! hash_equals($data['version'], $version)) {
                throw ValidationException::withMessages(['version' => __('attendance.reload')]);
            }
            /** @var TimetableSession $slot */
            $slot = $data['session'];
            $ids = $data['enrollments']->modelKeys();
            if ($ids === [] || count($marks) !== count($ids) || array_diff($ids, array_keys($marks))) {
                throw ValidationException::withMessages(['marks' => __('attendance.incomplete')]);
            }
            $before = $after = $rows = [];
            $now = now();
            foreach ($ids as $id) {
                $status = AttendanceStatus::from($marks[$id]);
                /** @var AttendanceRecord|null $old */
                $old = $data['records']->get($id);
                if ($old?->status === $status) {
                    continue;
                }
                $before[$id] = $old?->status->value;
                $after[$id] = $status->value;
                $rows[] = [
                    'branch_id' => $slot->batch->branch_id, 'session_id' => $slot->id,
                    'enrollment_id' => $id, 'status' => $status->value, 'marked_by' => $actor->id,
                    'marked_at' => $now, 'revision' => ($old->revision ?? 0) + 1,
                ];
            }
            if ($rows === []) {
                return;
            }
            $affected = $data['enrollments']->whereIn('id', array_keys($after))->pluck('student.user_id', 'id')->filter();
            $stats = app(StudentAttendance::class);
            $previous = $affected->isEmpty() ? [] : $stats->attendance($slot->batch, $affected->keys()->all());
            AttendanceRecord::query()->upsert($rows, ['session_id', 'enrollment_id'], ['status', 'marked_by', 'marked_at', 'revision']);
            $slot->update(['status' => SessionStatus::Held]);
            if ($previous) {
                $updated = $stats->attendance($slot->batch, $affected->keys()->all());
                $warnings = $affected->filter(fn ($user, $id) => ! $previous[$id]['below'] && $updated[$id]['below']);
                app(AcademicNotices::class)->send($slot->batch, 'warning', $warnings->all());
            }
            app(AuditLogger::class)->log('attendance.saved', $slot, ['marks' => $before], ['marks' => $after], $slot->batch->branch_id);
        }, 3);
    }
}
