<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Models;

use App\Modules\Academics\Models\Course;
use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Platform\Concerns\BelongsToBranch;
use App\Modules\Platform\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A course application (DATA_MODEL.md §3.2).
 *
 * The applicant is the account that submitted it; the profile holds the
 * personal details. Status moves through the funnel in `ApplicationStatus`, and
 * documents hang off the application rather than the person, because the same
 * person may apply again with a different document set.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $applicant_user_id
 * @property int $course_id
 * @property ApplicationStatus $status
 * @property string $source
 * @property Carbon|null $submitted_at
 * @property int|null $assigned_officer_id
 * @property Course|null $course
 * @property Applicant|null $applicant
 * @property AdmissionDecision|null $decision
 * @property User|null $applicantUser
 */
class Application extends Model
{
    use BelongsToBranch;

    protected $table = 'applications';

    /** @var list<string> */
    protected $fillable = [
        'branch_id',
        'applicant_user_id',
        'course_id',
        'status',
        'source',
        'submitted_at',
        'assigned_officer_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'submitted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function applicantUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_user_id');
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * The applicant's profile, where the personal details of this application
     * live. Keyed on the user account rather than the application, because the
     * same person may apply more than once.
     *
     * @return BelongsTo<Applicant, $this>
     */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class, 'applicant_user_id', 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignedOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_officer_id');
    }

    /** @return HasOne<AdmissionDecision, $this> */
    public function decision(): HasOne
    {
        return $this->hasOne(AdmissionDecision::class);
    }

    /**
     * Whether an officer may still decide: only a submitted or in-review
     * application waits for one. Everything else is history.
     */
    public function isAwaitingDecision(): bool
    {
        return in_array($this->status, [ApplicationStatus::Submitted, ApplicationStatus::UnderReview], true);
    }

    /** @return HasMany<ApplicationDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class);
    }
}
