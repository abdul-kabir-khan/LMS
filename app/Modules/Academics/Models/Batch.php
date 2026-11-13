<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Platform\Concerns\BelongsToBranch;
use App\Modules\Platform\Models\User;
use Database\Factories\BatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One scheduled run of a course at a branch.
 *
 * @property int $id
 * @property int $course_id
 * @property int $branch_id
 * @property string $code
 * @property Carbon $start_date
 * @property Carbon|null $end_date
 * @property int $capacity
 * @property CourseMode $mode
 * @property int|null $instructor_id
 * @property string|null $room
 * @property BatchStatus $status
 */
class Batch extends Model
{
    /** @use HasFactory<BatchFactory> */
    use BelongsToBranch, HasFactory, SoftDeletes;

    protected $table = 'batches';

    /** @var list<string> */
    protected $fillable = [
        'course_id',
        'branch_id',
        'code',
        'start_date',
        'end_date',
        'capacity',
        'mode',
        'instructor_id',
        'room',
        'status',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'capacity' => 'integer',
            'mode' => CourseMode::class,
            'status' => BatchStatus::class,
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<User, $this> */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    /** @return HasMany<TimetableSession, $this> */
    public function timetableSessions(): HasMany
    {
        return $this->hasMany(TimetableSession::class)->orderBy('sequence');
    }

    /** Seats left, never below zero. */
    public function remainingSeats(): int
    {
        return max(0, $this->capacity);
    }

    public static function newFactory(): BatchFactory
    {
        return BatchFactory::new();
    }
}
