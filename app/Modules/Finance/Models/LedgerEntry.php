<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\LedgerAccount;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * One line of the append-only financial journal (DATA_MODEL.md §3.5, FR-FIN-11).
 *
 * Rows are written once and never updated or deleted: reports are summed from the
 * ledger, so a correction is the next counter-entry, never an edit of history.
 */
class LedgerEntry extends Model
{
    /** Append-only, so there is no updated_at column to maintain. */
    public const UPDATED_AT = null;

    protected $table = 'ledger_entries';

    /** @var list<string> */
    protected $fillable = [
        'entry_date',
        'account',
        'debit_paisa',
        'credit_paisa',
        'reference_type',
        'reference_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'account' => LedgerAccount::class,
            'debit_paisa' => 'integer',
            'credit_paisa' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Ledger entries are append-only and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new LogicException('Ledger entries are append-only and cannot be deleted.');
        });
    }

    /** @return MorphTo<Model, $this> */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    /** Net effect of this entry: credits increase revenue, debits reduce it. */
    public function amount(): Money
    {
        return Money::fromPaisa($this->credit_paisa - $this->debit_paisa);
    }
}
