<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\RefundStatus;
use App\Modules\Platform\Concerns\BelongsToBranch;
use App\Modules\Platform\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A refund against a recorded payment (DATA_MODEL.md §3.5, FR-FIN-08).
 *
 * Requesting and approving are separate acts by two different people: a refund
 * row is created as `requested`, and only approval posts the reversal to the
 * ledger and issues the `CR-` credit receipt. Amounts are integer paisa.
 *
 * @property int $id
 * @property int $payment_id
 * @property int $branch_id
 * @property int $amount_paisa
 * @property string $reason
 * @property RefundStatus $status
 * @property int $requested_by
 * @property int|null $approved_by
 * @property Carbon|null $processed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Refund extends Model
{
    use BelongsToBranch;

    protected $table = 'refunds';

    /** @var list<string> */
    protected $fillable = [
        'payment_id',
        'branch_id',
        'amount_paisa',
        'reason',
        'status',
        'requested_by',
        'approved_by',
        'processed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount_paisa' => 'integer',
            'status' => RefundStatus::class,
            'processed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return HasOne<Receipt, $this> */
    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class);
    }

    public function amount(): Money
    {
        return Money::fromPaisa($this->amount_paisa);
    }

    public function isPending(): bool
    {
        return $this->status === RefundStatus::Requested;
    }
}
