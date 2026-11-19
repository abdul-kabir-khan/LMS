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
 * The recorded decision on an application (DATA_MODEL.md §3.2).
 *
 * Rows are never edited: a decision is what the applicant was told, so a mistake
 * is corrected by a new application, not by rewriting the reason someone was
 * rejected for. `decided_by` is nullable because a staff account may later be
 * deleted; the reason code and timestamp survive that.
 *
 * @property int $id
 * @property int $application_id
 * @property DecisionOutcome $decision
 * @property DecisionReason $reason_code
 * @property string|null $notes
 * @property int|null $decided_by
 * @property Carbon $decided_at
 * @property Application|null $application
 * @property User|null $decidedBy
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
