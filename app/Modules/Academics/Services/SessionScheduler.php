<?php

declare(strict_types=1);

namespace App\Modules\Academics\Services;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\TimetableSession;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Generates a batch timetable from a recurring weekly pattern (FR-ACA-03).
 *
 * Two invariants matter more than the convenience:
 *  - generation is idempotent, so re-running it never duplicates a sequence;
 *  - an instructor is never double-booked (FR-ACA-02). A conflict rejects the
 *    whole run rather than leaving half a timetable behind.
 */
final class SessionScheduler
{
    /**
     * @return int number of sessions created
     *
     * @throws ValidationException when the instructor already teaches in that slot
     */
    public function generateWeekly(
        Batch $batch,
        CarbonInterface $firstDate,
        string $startTime,
        int $durationMinutes,
    ): int {
        $batch->loadMissing('course');

        $total = max(1, (int) $batch->course->sessions_count);
        $existing = $batch->timetableSessions()->pluck('sequence')->all();

        $firstStart = CarbonImmutable::parse($firstDate->toDateString().' '.$startTime);
        $duration = max(1, $durationMinutes);

        $created = DB::transaction(function () use ($batch, $existing, $total, $firstStart, $duration): int {
            $created = 0;

            for ($sequence = 1; $sequence <= $total; $sequence++) {
                if (in_array($sequence, $existing, true)) {
                    continue;
                }

                $start = $firstStart->addWeeks($sequence - 1);
                $end = $start->addMinutes($duration);

                $this->assertInstructorIsFree($batch, $start, $end);

                TimetableSession::query()->create([
                    'batch_id' => $batch->id,
                    'sequence' => $sequence,
                    'date' => $start->toDateString(),
                    'starts_at' => $start->format('H:i:s'),
                    'ends_at' => $end->format('H:i:s'),
                    'room' => $batch->room,
                    'mode' => $batch->mode,
                    'status' => 'scheduled',
                ]);

                $batch->forceFill(['end_date' => $start->toDateString()])->save();

                $created++;
            }

            return $created;
        });

        return $created;
    }

    private function assertInstructorIsFree(Batch $batch, CarbonInterface $start, CarbonInterface $end): void
    {
        if ($batch->instructor_id === null) {
            return;
        }

        $overlap = TimetableSession::query()
            ->whereHas('batch', fn ($query) => $query
                ->where('instructor_id', $batch->instructor_id)
                ->whereKeyNot($batch->getKey()))
            ->whereDate('date', $start->toDateString())
            ->where('starts_at', '<', $end->format('H:i:s'))
            ->where('ends_at', '>', $start->format('H:i:s'))
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'start_time' => __('academics.session.instructor_conflict', [
                    'date' => $start->toDateString(),
                    'time' => $start->format('H:i'),
                ]),
            ]);
        }
    }
}
