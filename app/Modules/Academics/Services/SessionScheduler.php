<?php

declare(strict_types=1);

namespace App\Modules\Academics\Services;

use App\Modules\Academics\Enums\SessionStatus;
use App\Modules\Academics\Models\AttendanceRecord;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Platform\Models\Branch;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SessionScheduler
{
    public function generateWeekly(Batch $batch, CarbonInterface $firstDate, string $startTime, int $durationMinutes): int
    {
        return DB::transaction(function () use ($batch, $firstDate, $startTime, $durationMinutes): int {
            $batch = $this->lockBatch($batch);
            $total = max(1, (int) $batch->course->sessions_count);
            $existing = $batch->timetableSessions()->pluck('sequence')->all();
            $first = CarbonImmutable::parse($firstDate->toDateString().' '.$startTime);
            if ($durationMinutes < 1 || ! $first->isSameDay($first->addMinutes($durationMinutes))) {
                throw ValidationException::withMessages(['duration' => __('academics.session.invalid_range')]);
            }

            $created = 0;
            for ($sequence = 1; $sequence <= $total; $sequence++) {
                if (in_array($sequence, $existing, true)) {
                    continue;
                }
                $start = $first->addWeeks($sequence - 1);
                $this->persist($batch, new TimetableSession, [
                    'sequence' => $sequence,
                    'date' => $start->toDateString(),
                    'starts_at' => $start->format('H:i:s'),
                    'ends_at' => $start->addMinutes($durationMinutes)->format('H:i:s'),
                    'room' => $batch->room,
                    'mode' => $batch->mode,
                    'status' => SessionStatus::Scheduled,
                ]);
                $created++;
            }

            if ($created > 0) {
                $batch->update(['end_date' => $batch->timetableSessions()->reorder()->max('date')]);
            }

            return $created;
        }, 3);
    }

    /** @param array<string,mixed> $data */
    public function save(Batch $batch, array $data, ?TimetableSession $session = null): TimetableSession
    {
        return DB::transaction(function () use ($batch, $data, $session): TimetableSession {
            $batch = $this->lockBatch($batch);
            $slot = $session ? $batch->timetableSessions()->lockForUpdate()->findOrFail($session->id) : new TimetableSession;
            if ($slot->exists && AttendanceRecord::query()->where('session_id', $slot->id)->exists()) {
                throw ValidationException::withMessages(['date' => __('academics.session.recorded')]);
            }
            $saved = $this->persist($batch, $slot, $data);
            $batch->update(['end_date' => $batch->timetableSessions()->reorder()->max('date')]);

            return $saved;
        }, 3);
    }

    private function lockBatch(Batch $batch): Batch
    {
        // Two different batches can both see an empty room. Serialize writes at the branch.
        Branch::query()->lockForUpdate()->findOrFail($batch->branch_id);

        return Batch::query()->where('branch_id', $batch->branch_id)->lockForUpdate()->findOrFail($batch->id);
    }

    /** @param array<string,mixed> $data */
    private function persist(Batch $batch, TimetableSession $slot, array $data): TimetableSession
    {
        $slot->fill($data);
        $slot->batch_id = $batch->id;
        $slot->room = filled($slot->room) ? trim($slot->room) : null;
        $date = $slot->date->toDateString();
        $start = CarbonImmutable::parse($date.' '.$slot->starts_at);
        $end = CarbonImmutable::parse($date.' '.$slot->ends_at);
        if ($end->lessThanOrEqualTo($start)) {
            throw ValidationException::withMessages(['ends_at' => __('academics.session.invalid_range')]);
        }

        $others = TimetableSession::query()->when($slot->exists, fn ($query) => $query->whereKeyNot($slot->id));
        if ((clone $others)->where('batch_id', $batch->id)->where('sequence', $slot->sequence)->exists()) {
            throw ValidationException::withMessages(['sequence' => __('academics.session.duplicate')]);
        }
        if ($slot->status !== SessionStatus::Cancelled) {
            $overlaps = $others->where('status', '!=', SessionStatus::Cancelled)
                ->whereDate('date', $date)->where('starts_at', '<', $end->format('H:i:s'))
                ->where('ends_at', '>', $start->format('H:i:s'))
                ->whereHas('batch', fn ($query) => $query->where('branch_id', $batch->branch_id))
                ->with('batch')->get();
            foreach ($overlaps as $other) {
                $reason = match (true) {
                    $other->batch_id === $batch->id => 'batch_conflict',
                    $batch->instructor_id !== null && $batch->instructor_id === $other->batch->instructor_id => 'instructor_conflict',
                    $slot->room !== null && mb_strtolower(trim((string) $other->room)) === mb_strtolower($slot->room) => 'room_conflict',
                    default => null,
                };
                if ($reason !== null) {
                    throw ValidationException::withMessages(['starts_at' => __('academics.session.'.$reason, [
                        'date' => $date, 'time' => $start->format('H:i'), 'room' => $slot->room,
                    ])]);
                }
            }
        }
        $slot->starts_at = $start->format('H:i:s');
        $slot->ends_at = $end->format('H:i:s');
        $slot->save();

        return $slot;
    }
}
