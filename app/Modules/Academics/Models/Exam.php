<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use App\Modules\Academics\Enums\ExamStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents an exam administration for a course batch.
 *
 * An exam is associated with a timetable session and has marks entry.
 * Results can be published and certificates issued based on exam + attendance.
 *
 * @property int $id
 * @property int $session_id
 * @property string $title
 * @property string|null $description
 * @property int $full_marks
 * @property int $pass_marks
 * @property ExamStatus $status
 */
final class Exam extends Model
{
    protected $table = 'exams';

    protected $fillable = [
        'session_id',
        'title',
        'description',
        'full_marks',
        'pass_marks',
        'status',
    ];

    protected $casts = [
        'full_marks' => 'integer',
        'pass_marks' => 'integer',
        'status' => ExamStatus::class,
    ];

    /** @return BelongsTo<TimetableSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(TimetableSession::class);
    }

    /** @return HasMany<MarkEntry, $this> */
    public function markEntries(): HasMany
    {
        return $this->hasMany(MarkEntry::class);
    }
}
