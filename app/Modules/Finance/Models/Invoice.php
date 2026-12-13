<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Enums\RefundStatus;
use App\Modules\Platform\Concerns\BelongsToBranch;
use App\Modules\Platform\Models\Branch;
use App\Support\Money;
use Carbon\CarbonInterface;
use Database\Factories\Modules\Finance\Models\InvoiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An invoice issued against a fee assignment (DATA_MODEL.md §3.5).
 *
 * `amount_paisa` is the authoritative total and equals the sum of its lines.
 * Generation is idempotent per `(enrollment_id, plan_key)`, so re-running the
 * invoice action never duplicates an invoice for the same enrollment + plan.
 *
 * Recorded payments settle it: the outstanding balance is the total minus what
 * has been paid. Receipts and refunds are later slices.
 *
 * @property int $id
 * @property string $number
 * @property int $enrollment_id
 * @property int $branch_id
 * @property CarbonInterface $issued_at
 * @property CarbonInterface $due_date
 * @property int $amount_paisa
 * @property InvoiceStatus $status
 * @property string $plan_key
 * @property-read Branch|null $branch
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

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Refunds recorded against this invoice's payments.
     *
     * A refund belongs to a payment, not to an invoice, so this goes through
     * `payments`: declaring it as `hasMany(Refund::class, 'payment_id')` matched
     * `refunds.payment_id` against the *invoice* id, which only works while the
     * two id sequences happen to line up.
     *
     * @return HasManyThrough<Refund, Payment, $this>
     */
    public function refunds(): HasManyThrough
    {
        return $this->hasManyThrough(Refund::class, Payment::class);
    }

    /** @return HasMany<Installment, $this> */
    public function installments(): HasMany
    {
        return $this->hasMany(Installment::class)->orderBy('sequence');
    }

    public function nextDueInstallment(): ?Installment
    {
        return $this->installments->first(fn (Installment $installment): bool => ! $installment->isPaid());
    }

    public function total(): Money
    {
        return Money::fromPaisa($this->amount_paisa);
    }

    public function paid(): Money
    {
        return Money::fromPaisa($this->paidPaisa());
    }

    /** The amount still owed: the total minus what has been paid, never negative. */
    public function outstanding(): Money
    {
        if ($this->status === InvoiceStatus::Void) {
            return Money::zero();
        }

        return Money::fromPaisa(max(0, $this->amount_paisa - $this->paidPaisa()));
    }

    /**
     * Total recorded against this invoice.
     *
     * Tables load this with `withSum('payments', 'amount_paisa')`; when that
     * aggregate is on the row it is read instead of a query per invoice.
     */
    public function refundsSumPaisa(): int
    {
        if (array_key_exists('approved_refunds_paisa', $this->attributes)) {
            return (int) $this->attributes['approved_refunds_paisa'];
        }

        // Through the payments join both tables carry `amount_paisa`, so the
        // column has to say which one it means.
        return (int) $this->refunds()
            ->where('refunds.status', RefundStatus::Approved)
            ->sum('refunds.amount_paisa');
    }

    public function paidPaisa(): int
    {
        if (array_key_exists('payments_sum_amount_paisa', $this->attributes)) {
            return (int) $this->attributes['payments_sum_amount_paisa'] - $this->refundsSumPaisa();
        }

        return (int) $this->payments()->sum('amount_paisa') - $this->refundsSumPaisa();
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
