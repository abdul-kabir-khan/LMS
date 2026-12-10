<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\InstallmentStatus;
use App\Support\Money;
use Carbon\CarbonInterface;
use Database\Factories\Modules\Finance\Models\InstallmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One scheduled payment on an invoice (DATA_MODEL.md §3.5).
 *
 * The rows are a partition of the invoice total: their amounts sum to
 * `invoices.amount_paisa` and payments settle them in sequence. Anything that
 * asks "how late is this student" or "what is due next" reads these rows rather
 * than the invoice's single `due_date`, which is only the final date.
 *
 * The model is not branch-scoped on its own (it has no `branch_id`): it reaches
 * a branch through its invoice, which is the scoped record.
 *
 * @property int $id
 * @property int $invoice_id
 * @property int $sequence
 * @property CarbonInterface $due_date
 * @property int $amount_paisa
 * @property int $paid_paisa
 * @property InstallmentStatus $status
 * @property CarbonInterface|null $reminded_at
 * @property-read Invoice|null $invoice
 */
class Installment extends Model
{
    /** @use HasFactory<InstallmentFactory> */
    use HasFactory;

    protected $table = 'installments';

    /** @var list<string> */
    protected $fillable = [
        'invoice_id',
        'sequence',
        'due_date',
        'amount_paisa',
        'paid_paisa',
        'status',
        'reminded_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'amount_paisa' => 'integer',
            'paid_paisa' => 'integer',
            'due_date' => 'date',
            'status' => InstallmentStatus::class,
            'reminded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function amount(): Money
    {
        return Money::fromPaisa($this->amount_paisa);
    }

    public function paid(): Money
    {
        return Money::fromPaisa($this->paid_paisa);
    }

    /** What is still owed on this installment, never negative. */
    public function outstanding(): Money
    {
        return Money::fromPaisa(max(0, $this->amount_paisa - $this->paid_paisa));
    }

    public function isPaid(): bool
    {
        return $this->status === InstallmentStatus::Paid;
    }

    /**
     * True once the due date has passed with money still owed.
     *
     * Past the due date the money is late even on the due date itself, so the
     * comparison is "due before today", not "before now": a payment taken on the
     * due date is on time.
     */
    public function isOverdue(?CarbonInterface $asOf = null): bool
    {
        if ($this->isPaid()) {
            return false;
        }

        $asOf ??= now();

        return $this->due_date->toDateString() < $asOf->toDateString();
    }

    /** Whole days late; 0 when not overdue. */
    public function daysOverdue(?CarbonInterface $asOf = null): int
    {
        if (! $this->isOverdue($asOf)) {
            return 0;
        }

        $asOf ??= now();

        return (int) $this->due_date->startOfDay()->diffInDays($asOf->copy()->startOfDay());
    }

    public static function newFactory(): InstallmentFactory
    {
        return InstallmentFactory::new();
    }
}
