<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single marks entry for a student in an exam.
 *
 * Stores the scored marks and automatically computes the percentage.
 *
 * @property int $id
 * @property int $exam_id
 * @property int $student_id
 * @property int|null $scored_marks
 * @property-read float|null $percentage
 * @property-read bool $passed
 */
final class MarkEntry extends Model
{
    protected $table = 'mark_entries';

    protected $fillable = [
        'exam_id',
        'student_id',
        'scored_marks',
    ];

    protected $casts = [
        'scored_marks' => 'integer',
    ];

    /** @return BelongsTo<Exam, $this> */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** Computed percentage from scored/full marks. */
    public function getPercentageAttribute(): ?float
    {
        if ($this->scored_marks === null || $this->exam->full_marks <= 0) {
            return null;
        }

        return round(($this->scored_marks / $this->exam->full_marks) * 100, 2);
    }

    /** Check if the student passed based on pass_marks threshold. */
    public function getPassedAttribute(): bool
    {
        if ($this->scored_marks === null || $this->exam->pass_marks <= 0) {
            return false;
        }

        return $this->scored_marks >= $this->exam->pass_marks;
    }
}
