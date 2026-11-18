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

    /** @return HasMany<ApplicationDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class);
    }
}
