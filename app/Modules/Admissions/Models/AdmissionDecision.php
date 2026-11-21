<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Models;

use App\Modules\Admissions\Enums\DecisionOutcome;
use App\Modules\Admissions\Enums\DecisionReason;
use App\Modules\Platform\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The officer's decision on an application (DATA_MODEL.md §3.2).
 *
 * Kept as its own row because it records who decided what and why, and the
 * reason outlives any later change to the application's status.
 *
 * @property int $id
 * @property int $application_id
 * @property DecisionOutcome $decision
 * @property DecisionReason $reason_code
 * @property string|null $notes The text the applicant is emailed and sees on their status page.
 * @property string|null $internal_notes Staff-only remarks; never shown to the applicant.
 * @property int|null $decided_by
 * @property Carbon $decided_at
 * @property-read Application|null $application
 * @property-read User|null $decidedBy
 */
class AdmissionDecision extends Model
{
    protected $table = 'admission_decisions';

    /** @var list<string> */
    protected $fillable = [
        'application_id',
        'decision',
        'reason_code',
        'notes',
        'internal_notes',
        'decided_by',
        'decided_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'decision' => DecisionOutcome::class,
            'reason_code' => DecisionReason::class,
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
