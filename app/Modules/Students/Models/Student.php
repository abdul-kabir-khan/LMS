<?php

declare(strict_types=1);

namespace App\Modules\Students\Models;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Platform\Concerns\BelongsToBranch;
use App\Modules\Platform\Services\SequenceAllocator;
use App\Modules\Platform\Services\Settings;
use App\Modules\Students\Enums\StudentStatus;
use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * A student belongs to one branch and carries a branch-unique student number
 * (DATA_MODEL.md §3.3).
 *
 * @property int $id
 * @property int $branch_id
 * @property int|null $user_id
 * @property string $student_no
 * @property string $first_name
 * @property string $last_name
 * @property Carbon|null $dob
 * @property string|null $gender
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $cnic
 * @property string|null $address
 * @property StudentStatus $status
 * @property Carbon|null $admitted_at
 */
class Student extends Model
{
    /** @use HasFactory<StudentFactory> */
    use BelongsToBranch, HasFactory, Notifiable, SoftDeletes;

    protected $table = 'students';

    /**
     * A new student is active unless told otherwise. Declared here as well as in
     * the migration so a just-created model reports its real status without a
     * refresh.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
    ];

    /** @var list<string> */
    protected $fillable = [
        'branch_id',
        'user_id',
        'student_no',
        'first_name',
        'last_name',
        'dob',
        'gender',
        'phone',
        'email',
        'cnic',
        'address',
        'status',
        'admitted_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'dob' => 'date',
            'admitted_at' => 'date',
            'status' => StudentStatus::class,
        ];
    }

    /**
     * The student number comes from a branch/year sequence, never from a count
     * of existing rows: two concurrent admissions must not collide, and a
     * removed student must not free their number.
     */
    protected static function booted(): void
    {
        static::creating(function (Student $student): void {
            if (filled($student->student_no)) {
                return;
            }

            if ($student->branch_id === null) {
                throw ValidationException::withMessages([
                    'branch_id' => __('academics.student.branch_required'),
                ]);
            }

            $student->student_no = self::nextStudentNo($student->branch_id);
        });

        static::saving(function (Student $student): void {
            $duplicate = self::withoutBranchScope(
                // @allow-cross-branch: the duplicate check is scoped to the student's own branch
                fn (): bool => self::query()
                    ->where('branch_id', $student->branch_id)
                    ->whereKeyNot($student->getKey() ?? 0)
                    ->where('student_no', $student->student_no)
                    ->exists(),
            );

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'student_no' => __('academics.student.code_taken'),
                ]);
            }
        });
    }

    public static function nextStudentNo(int $branchId): string
    {
        $year = (int) now()->format('Y');
        $sequence = app(SequenceAllocator::class)->next("student_no:{$branchId}:{$year}");

        // Format comes from settings (falling back to config/institute.php), so a
        // branch rollout can change the prefix or padding without a deploy.
        $settings = app(Settings::class);
        $prefix = $settings->studentNumberPrefix();
        $padding = $settings->studentNumberPadding();

        return sprintf('%s-%d-%s', $prefix, $year, str_pad((string) $sequence, $padding, '0', STR_PAD_LEFT));
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * Status changes are explicit moves (DATA_MODEL.md §3.3). Anything else is
     * rejected, so a withdrawn student returns only through the reinstate
     * transition, never by a free-form status write.
     */
    public function transitionTo(StudentStatus $target): void
    {
        if (! $this->status->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => __('academics.student.invalid_transition', [
                    'from' => $this->status->getLabel(),
                    'to' => $target->getLabel(),
                ]),
            ]);
        }

        $this->update(['status' => $target]);
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** @return HasMany<StudentDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class);
    }

    /**
     * Guardians are shared people, not student attributes: siblings share one
     * guardian record. `is_primary` marks who is contacted first.
     *
     * @return BelongsToMany<Guardian, $this, StudentGuardian, 'pivot'>
     */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'student_guardians')
            ->using(StudentGuardian::class)
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public static function newFactory(): StudentFactory
    {
        return StudentFactory::new();
    }
}
