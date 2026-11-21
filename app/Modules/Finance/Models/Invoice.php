<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Platform\Concerns\BelongsToBranch;
use App\Modules\Platform\Models\Branch;
use App\Support\Money;
use Database\Factories\Modules\Finance\Models\InvoiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An invoice issued against a fee assignment (DATA_MODEL.md §3.5).
 *
 * `amount_paisa` is the authoritative total and equals the sum of its lines.
 * Generation is idempotent per `(enrollment_id, plan_key)`, so re-running the
 * invoice action never duplicates an invoice for the same enrollment + plan.
 *
 * Payments, ledger entries and receipts are later slices; this slice issues a
 * single full-balance invoice and stops at `issued`.
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use BelongsToBranch, HasFactory;

    protected $table = 'invoices';

    /** @var list<string> */
    protected $fillable = [
        'number',
        'enrollment_id',
        'branch_id',
        'issued_at',
        'due_date',
        'amount_paisa',
        'status',
        'plan_key',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount_paisa' => 'integer',
            'status' => InvoiceStatus::class,
            'issued_at' => 'date',
            'due_date' => 'date',
        ];
    }

    /** @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /** @return HasOne<FeeAssignment, $this> */
    public function feeAssignment(): HasOne
    {
        return $this->hasOne(FeeAssignment::class, 'enrollment_id', 'enrollment_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function total(): Money
    {
        return Money::fromPaisa($this->amount_paisa);
    }

    /** The amount still owed; for slice 1 this is the full amount until paid/void. */
    public function outstanding(): Money
    {
        return match ($this->status) {
            InvoiceStatus::Paid, InvoiceStatus::Void => Money::zero(),
            default => $this->total(),
        };
    }

    public function isIssued(): bool
    {
        return $this->status === InvoiceStatus::Issued;
    }

    public function isSettled(): bool
    {
        return $this->status === InvoiceStatus::Paid || $this->status === InvoiceStatus::Void;
    }

    public static function newFactory(): InvoiceFactory
    {
        return InvoiceFactory::new();
    }
}
