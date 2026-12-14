<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Admissions\Models\Offer;
use App\Modules\Platform\Concerns\BelongsToBranch;
use App\Modules\Platform\Models\User;
use Database\Factories\BatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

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

    /**
     * Turn a duplicate batch code into a field-level validation error instead of
     * a database error. The unique index remains the final guard; this makes the
     * failure readable for every caller, not just the panel form.
     */
    protected static function booted(): void
    {
        static::saving(function (Batch $batch): void {
            if (blank($batch->code) || $batch->branch_id === null) {
                return;
            }

            $duplicate = self::withoutBranchScope(
                // @allow-cross-branch: the duplicate check is scoped to the batch's own branch
                fn (): bool => self::query()
                    ->where('branch_id', $batch->branch_id)
                    ->whereKeyNot($batch->getKey() ?? 0)
                    ->where('code', $batch->code)
                    ->exists(),
            );

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => __('academics.batch.code_taken'),
                ]);
            }
        });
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

    /** @return HasMany<Exam, $this> */
    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class)->orderBy('id');
    }

    /** @return HasMany<TimetableSession, $this> */
    public function timetableSessions(): HasMany
    {
        return $this->hasMany(TimetableSession::class)->orderBy('sequence');
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** @return HasMany<Enrollment, $this> */
    public function activeEnrollments(): HasMany
    {
        return $this->enrollments()->where('status', EnrollmentStatus::Active->value);
    }

    /**
     * Seats left, never below zero. A capacity of zero means "no limit", which
     * is how a batch is created before its room is known.
     */
    public function remainingSeats(?int $convertingApplication = null): ?int
    {
        if ($this->capacity === 0) {
            return null;
        }

        $active = $this->active_enrollments_count ?? $this->activeEnrollments()->count();
        $held = $convertingApplication === null
            ? ($this->held_offers_count ?? $this->heldOffers()->count())
            : $this->heldOffers()->where('application_id', '!=', $convertingApplication)->count();

        return max(0, $this->capacity - $active - $held);
    }

    /** @return HasMany<Offer, $this> */
    public function heldOffers(): HasMany
    {
        return $this->hasMany(Offer::class)->where('seat_held', true)
            ->where(fn ($query) => $query->whereNotNull('accepted_at')->orWhere('expires_at', '>', now()));
    }

    public function hasSeats(?int $convertingApplication = null): bool
    {
        $remaining = $this->remainingSeats($convertingApplication);

        return $remaining === null || $remaining > 0;
    }

    public static function newFactory(): BatchFactory
    {
        return BatchFactory::new();
    }
}
