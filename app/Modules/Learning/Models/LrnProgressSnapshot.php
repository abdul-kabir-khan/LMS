<?php

declare(strict_types=1);

namespace App\Modules\Learning\Models;

use App\Modules\Academics\Models\Enrollment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One day's read-only view of a student's progress in a Moodle course
 * (DATA_MODEL.md §3.6).
 *
 * The IMS never computes learning data; it stores what Moodle reported at pull
 * time. `captured_at` is the day's start so a re-run updates the same row: the
 * series is one point per enrolment per day.
 *
 * Null completion means "not tracked", not "0% complete" (docs §3.4).
 *
 * @property int $id
 * @property int $enrollment_id
 * @property int|null $completion_percent
 * @property int|null $activities_completed
 * @property int|null $activities_total
 * @property float|null $course_grade
 * @property Carbon|null $last_access_at
 * @property Carbon $captured_at
 */
final class LrnProgressSnapshot extends Model
{
    protected $table = 'lrn_progress_snapshots';

    protected $fillable = [
        'enrollment_id',
        'completion_percent',
        'activities_completed',
        'activities_total',
        'course_grade',
        'last_access_at',
        'captured_at',
    ];

    protected $casts = [
        'enrollment_id' => 'integer',
        'completion_percent' => 'integer',
        'activities_completed' => 'integer',
        'activities_total' => 'integer',
        // A grade is a Moodle number, not money: a float keeps SQLite and
        // Postgres answering the same way.
        'course_grade' => 'float',
        'last_access_at' => 'datetime',
        'captured_at' => 'datetime',
    ];

    /** @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /**
     * Record this day's reading for an enrolment, replacing an earlier one.
     *
     * A retried pull and a manual refresh must not create a second row for the
     * same state, so the write is an update-or-create on the day.
     *
     * @param  array{completion_percent: int|null, activities_completed: int|null, activities_total: int|null, course_grade: float|null, last_access_at: Carbon|null}  $progress
     */
    public static function recordForDay(int $enrollmentId, array $progress, ?Carbon $day = null): self
    {
        return self::query()->updateOrCreate(
            [
                'enrollment_id' => $enrollmentId,
                'captured_at' => ($day ?? now())->copy()->startOfDay(),
            ],
            [
                'completion_percent' => $progress['completion_percent'],
                'activities_completed' => $progress['activities_completed'],
                'activities_total' => $progress['activities_total'],
                'course_grade' => $progress['course_grade'],
                'last_access_at' => $progress['last_access_at'],
            ],
        );
    }
}
