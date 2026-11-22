<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\PaymentMethod;
use App\Modules\Platform\Concerns\BelongsToBranch;
use App\Modules\Platform\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Money received against an invoice, recorded by an identified collector
 * (DATA_MODEL.md §3.5, FR-FIN-05).
 *
 * A payment is a stored fact: it is never re-priced, and the invoice it settles is
 * derived from it rather than the other way around (ADR-011). Every payment posts
 * one `ledger_entries` row when it is recorded.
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

    /** @return MorphMany<LedgerEntry, $this> */
    public function ledgerEntries(): MorphMany
    {
        return $this->morphMany(LedgerEntry::class, 'reference');
    }

    public function amount(): Money
    {
        return Money::fromPaisa($this->amount_paisa);
    }
}
