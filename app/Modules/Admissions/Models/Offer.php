<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Models;

use App\Modules\Academics\Models\Batch;
use App\Modules\Platform\Models\User;
use Database\Factories\Modules\Admissions\Models\OfferFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A seat offered to an approved application, with a deadline.
 *
 * @property int $id
 * @property int $application_id
 * @property int $batch_id
 * @property int|null $issued_by
 * @property Carbon|null $issued_at
 * @property Carbon $expires_at
 * @property bool $seat_held
 * @property int|null $accepted_by
 * @property Carbon|null $accepted_at
 * @property int|null $declined_by
 * @property Carbon|null $declined_at
 * @property Carbon|null $released_at
 * @property-read Application|null $application
 * @property-read Batch|null $batch
 */
class Offer extends Model
{
    /** @use HasFactory<OfferFactory> */
    use HasFactory;

    protected $table = 'offers';

    /** @var list<string> */
    protected $fillable = [
        'application_id',
        'batch_id',
        'issued_by',
        'issued_at',
        'expires_at',
        'seat_held',
        'accepted_by',
        'accepted_at',
        'declined_by',
        'declined_at',
        'released_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'seat_held' => 'boolean',
            'expires_at' => 'datetime',
            'issued_at' => 'datetime',
            'accepted_at' => 'datetime',
            'declined_at' => 'datetime',
            'released_at' => 'datetime',
        ];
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

    /** @return BelongsTo<User, $this> */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /** @return BelongsTo<User, $this> */
    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function declinedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'declined_by');
    }

    /** An unanswered offer that still holds its seat and has time left. */
    public function isPending(): bool
    {
        return $this->seat_held
            && $this->accepted_at === null
            && $this->declined_at === null
            && $this->expires_at->isFuture();
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    public function isDeclined(): bool
    {
        return $this->declined_at !== null;
    }
}
