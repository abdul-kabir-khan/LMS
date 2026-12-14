<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Admissions\Models\Application;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Platform\Concerns\BelongsToBranch;
use App\Modules\Students\Models\Student;
use App\Support\Money;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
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
 * @property int|null $application_id
 * @property int|null $fee_structure_id The price version agreed at enrolment.
 * @property int|null $fee_paisa The agreed total, copied from that version.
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
        'application_id',
        'fee_structure_id',
        'fee_paisa',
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
            'learning_course_id' => 'integer',
            'learning_suspended' => 'boolean',
            'enrolled_at' => 'date',
            'fee_paisa' => 'integer',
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

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<FeeStructure, $this> */
    public function feeStructure(): BelongsTo
    {
        return $this->belongsTo(FeeStructure::class);
    }

    /** The fee agreed at enrolment, or null when the course had no price yet. */
    public function fee(): ?Money
    {
        return $this->fee_paisa === null ? null : Money::fromPaisa($this->fee_paisa);
    }

    /** @return HasOne<PublishedResult, $this> */
    public function result(): HasOne
    {
        return $this->hasOne(PublishedResult::class);
    }

    /** @return HasOne<Certificate, $this> */
    public function certificate(): HasOne
    {
        return $this->hasOne(Certificate::class)->latestOfMany();
    }

    /** @return HasOne<Invoice, $this> */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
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
