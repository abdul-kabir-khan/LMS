<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\PaymentMethod;
use App\Modules\Platform\Concerns\BelongsToBranch;
use App\Modules\Platform\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Money received against an invoice, either collected by staff or confirmed by a
 * provider's signed callback (DATA_MODEL.md §3.5, FR-FIN-05, FR-FIN-06).
 *
 * A payment is a stored fact: it is never re-priced, and the invoice it settles is
 * derived from it rather than the other way around (ADR-011). Every payment posts
 * one `ledger_entries` row when it is recorded. `gateway_txn_id` is null for
 * offline collections and unique when present, so a retried callback cannot
 * credit the same money twice.
 */
class Payment extends Model
{
    use BelongsToBranch;

    protected $table = 'payments';

    /** @var list<string> */
    protected $fillable = [
        'invoice_id',
        'branch_id',
        'method',
        'amount_paisa',
        'paid_at',
        'reference',
        'gateway_txn_id',
        'recorded_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount_paisa' => 'integer',
            'method' => PaymentMethod::class,
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return HasMany<Receipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class)->orderBy('id');
    }

    public function amount(): Money
    {
        return Money::fromPaisa($this->amount_paisa);
    }
}
