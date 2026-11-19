<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Models;

use App\Modules\Academics\Models\Batch;
use App\Modules\Platform\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An offer of a seat in a batch (DATA_MODEL.md §3.2).
 *
 * The row is the record of a promise with a deadline, so it is never reissued or
 * re-dated: decline and expiry are captured on the same row, and the application
 * status follows them.
 *
 * `seat_held` is what capacity counts against. It stays true when the offer is
 * accepted — the seat is still spoken for — and is released only by a decline, by
 * the expiry job, or by conversion, which replaces it with a real enrollment.
 *
 * @property int $id
 * @property int $application_id
 * @property int $batch_id
 * @property Carbon $expires_at
 * @property bool $seat_held
 * @property Carbon|null $accepted_at
 * @property Carbon|null $declined_at
 * @property int|null $offered_by
 * @property Application|null $application
 * @property Batch|null $batch
 * @property User|null $offeredBy
 */
class Offer extends Model
{
    protected $table = 'offers';

    /** @var list<string> */
    protected $fillable = [
        'application_id',
        'batch_id',
        'expires_at',
        'seat_held',
        'accepted_at',
        'declined_at',
        'offered_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'declined_at' => 'datetime',
            'seat_held' => 'boolean',
        ];
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function offeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'offered_by');
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    public function isDeclined(): bool
    {
        return $this->declined_at !== null;
    }

    public function isExpired(): bool
    {
        return ! $this->isAccepted() && ! $this->isDeclined() && $this->expires_at->isPast();
    }

    /** Still answerable: held, unanswered and inside its deadline. */
    public function isPending(): bool
    {
        return $this->seat_held && ! $this->isAccepted() && ! $this->isDeclined() && ! $this->isExpired();
    }
}
