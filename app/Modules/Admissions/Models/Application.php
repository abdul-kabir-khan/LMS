<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Models;

use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Platform\Models\User;
use Database\Factories\Modules\Admissions\Models\ApplicationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * An application for a course, reviewed and then offered a seat.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $applicant_user_id
 * @property int $course_id
 * @property ApplicationStatus $status
 * @property string $source
 * @property Carbon|null $submitted_at
 * @property Carbon|null $applicant_viewed_at When the applicant last opened their status page.
 * @property int|null $assigned_officer_id
 * @property-read User|null $applicant
 * @property-read Applicant|null $applicantProfile
 * @property-read Course|null $course
 * @property-read AdmissionDecision|null $decision
 * @property-read Offer|null $offer
 * @property-read Enrollment|null $enrollment The student record created by conversion.
 */
class Application extends Model
{
    /** @use HasFactory<ApplicationFactory> */
    use HasFactory;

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
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_user_id');
    }

    /**
     * The applicant's profile: the personal details that live beside the account.
     *
     * @return HasOne<Applicant, $this>
     */
    public function applicantProfile(): HasOne
    {
        return $this->hasOne(Applicant::class, 'user_id', 'applicant_user_id');
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return HasOne<AdmissionDecision, $this> */
    public function decision(): HasOne
    {
        return $this->hasOne(AdmissionDecision::class);
    }

    /** @return HasMany<ApplicationDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class);
    }

    /** @return HasOne<Offer, $this> */
    public function offer(): HasOne
    {
        return $this->hasOne(Offer::class);
    }

    /** @return HasOne<Enrollment, $this> */
    public function enrollment(): HasOne
    {
        return $this->hasOne(Enrollment::class);
    }

    /**
     * Whether an officer can still decide this application: it has been sent in
     * and no decision row exists yet.
     */
    public function isAwaitingDecision(): bool
    {
        return in_array($this->status, [ApplicationStatus::Submitted, ApplicationStatus::UnderReview], true);
    }
}
