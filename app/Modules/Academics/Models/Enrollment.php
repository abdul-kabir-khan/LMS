<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Platform\Concerns\BelongsToBranch;
use App\Modules\Students\Models\Student;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One student sitting one batch (DATA_MODEL.md §3.4).
 *
 * The LMS columns are references to Moodle plus a sync timestamp; learning data
 * itself lives in Moodle.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $student_id
 * @property int $batch_id
 * @property Carbon $enrolled_at
 * @property EnrollmentStatus $status
 * @property int|null $lms_enrollment_id
 * @property int|null $lms_user_id
 * @property Carbon|null $lms_synced_at
 */
class Enrollment extends Model
{
    /** @use HasFactory<EnrollmentFactory> */
    use BelongsToBranch, HasFactory;

    protected $table = 'enrollments';

    /** @var list<string> */
    protected $fillable = [
        'branch_id',
        'student_id',
        'batch_id',
        'enrolled_at',
        'status',
        'lms_enrollment_id',
        'lms_user_id',
        'lms_synced_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'enrolled_at' => 'date',
            'status' => EnrollmentStatus::class,
            'lms_synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function occupiesSeat(): bool
    {
        return $this->status->occupiesSeat();
    }

    public static function newFactory(): EnrollmentFactory
    {
        return EnrollmentFactory::new();
    }
}
