<?php

declare(strict_types=1);

namespace App\Modules\Finance\Services;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Finance\Enums\DiscountStatus;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Enums\LedgerAccount;
use App\Modules\Finance\Enums\PaymentMethod;
use App\Modules\Finance\Models\Discount;
use App\Modules\Finance\Models\FeeAssignment;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\InvoiceLine;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Platform\Models\File;
use App\Modules\Platform\Services\SequenceAllocator;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Money operations for an enrollment: fee assignment snapshot, discount approval,
 * idempotent invoice generation, and payments against an invoice.
 *
 * Amounts are stored, not recomputed later (ADR-011). The invoice is derived from
 * the fee assignment, which is derived from the enrollment's locked fee, which is
 * derived from the fee structure version in force at enrollment (ADR-013).
 */
final class FinanceService
{
    /** Relations reloaded after an invoice write, so callers see committed state. */
    private const REFRESH_RELATIONS = ['lines', 'feeAssignment', 'branch', 'enrollment.branch'];

    public function __construct(
        private readonly SequenceAllocator $sequences,
        private readonly ReceiptPdf $receipts,
    ) {}

    /**
     * Snapshot the enrollment's agreed fee into a fee assignment.
     *
     * Idempotent per enrollment: re-running for an enrollment that already has an
     * assignment returns the existing one rather than duplicating it.
     */
    public function assignFeeFor(Enrollment $enrollment): FeeAssignment
    {
        return DB::transaction(function () use ($enrollment): FeeAssignment {
            $existing = FeeAssignment::withoutBranchScope(fn () => FeeAssignment::query()
                ->where('enrollment_id', $enrollment->getKey())
                ->first());

            if ($existing !== null) {
                return $existing;
            }

            $base = $enrollment->fee_paisa;
            $feeStructure = $enrollment->feeStructure;

            return FeeAssignment::create([
                'branch_id' => $enrollment->branch_id,
                'enrollment_id' => $enrollment->getKey(),
                'fee_structure_id' => $feeStructure?->getKey(),
                'base_paisa' => $base,
                'discount_paisa' => 0,
                'payable_paisa' => $base,
                'plan' => ['key' => 'full'],
            ]);
        });
    }

    /**
     * Approve a pending discount request and write the approved amount into the
     * fee assignment, so the invoice balance reflects the agreed discount.
     *
     * The approved amount is stored on the fee assignment; it is never recomputed
     * from the discount request later (ADR-011). A request can be approved only
     * once.
     *
     * @param  Discount  $discount  must be pending
     */
    public function approveDiscount(Discount $discount, Model $approver): FeeAssignment
    {
        if (! $discount->isPending()) {
            throw new \InvalidArgumentException('Only a pending discount can be approved.');
        }

        return DB::transaction(function () use ($discount, $approver): FeeAssignment {
            $discount->forceFill([
                'status' => DiscountStatus::Approved,
                'approved_by' => $approver->getKey(),
            ])->save();

            $assignment = $this->assignmentForEnrollment($discount->enrollment_id);

            $discountAmount = $this->resolvedDiscountAmount($discount, $assignment->base_paisa);

            $assignment->forceFill([
                'discount_paisa' => $discountAmount,
                'payable_paisa' => max(0, $assignment->base_paisa - $discountAmount),
            ])->save();

            return $assignment;
        });
    }

    /**
     * Reject a pending discount request.
     *
     * @param  Discount  $discount  must be pending
     */
    public function rejectDiscount(Discount $discount, Model $actor, string $note = ''): void
    {
        if (! $discount->isPending()) {
            throw new \InvalidArgumentException('Only a pending discount can be rejected.');
        }

        DB::transaction(function () use ($discount, $actor, $note): void {
            $discount->forceFill([
                'status' => DiscountStatus::Rejected,
                'approved_by' => $actor->getKey(),
                'rejection_note' => $note,
            ])->save();
        });
    }

    /**
     * Generate an invoice for an enrollment, idempotently per `(enrollment_id, plan_key)`.
     *
     * If an issued/paid/void invoice already exists for that enrollment + plan, it is
     * returned untouched: an issued invoice is a committed record, so a later
     * discount or fee change never re-prices it behind the student's back. If only
     * a draft exists, it is completed. Otherwise a new invoice is created with lines
     * derived from the fee assignment, issued with a sequential number, and the fee
     * assignment's payable amount is the authoritative total.
     *
     * For slice 1 the only supported plan is `full`, which issues one invoice for
     * the entire payable balance. Installments are a later slice.
     */
    public function generateInvoice(
        Enrollment $enrollment,
        bool $issue = true,
        ?CarbonInterface $issuedAt = null,
        ?CarbonInterface $dueDate = null,
        string $planKey = 'full',
    ): Invoice {
        $assignment = $this->assignmentForEnrollment($enrollment->getKey());

        $existing = Invoice::withoutBranchScope(fn () => Invoice::query()
            ->where('enrollment_id', $enrollment->getKey())
            ->where('plan_key', $planKey)
            ->first());

        if ($existing !== null) {
            return $this->ensureIssued($existing, $issue, $issuedAt, $dueDate, $assignment);
        }

        return DB::transaction(function () use ($enrollment, $assignment, $issue, $issuedAt, $dueDate, $planKey): Invoice {
            $number = $issue ? $this->numberForEnrollment($enrollment) : null;

            $invoice = Invoice::create([
                'branch_id' => $enrollment->branch_id,
                'enrollment_id' => $enrollment->getKey(),
                'number' => $number,
                'issued_at' => $issuedAt?->toDateString() ?? now()->toDateString(),
                'due_date' => $dueDate?->toDateString() ?? now()->addDays(30)->toDateString(),
                'amount_paisa' => $assignment->payable_paisa,
                'status' => $issue ? InvoiceStatus::Issued : InvoiceStatus::Draft,
                'plan_key' => $planKey,
            ]);

            $this->addLinesFor($invoice, $assignment);

            return $invoice->fresh(['lines', 'feeAssignment']);
        });
    }

    /**
     * Generate an invoice number for an enrollment using its branch code.
     *
     * @param  Enrollment  $enrollment  must have its branch loaded or accessible via branch_id
     */
    private function numberForEnrollment(Enrollment $enrollment): string
    {
        if (! $enrollment->relationLoaded('branch')) {
            $enrollment->load('branch');
        }

        $branch = $enrollment->branch;
        $branchCode = $branch !== null ? $branch->code : 'XX';

        $seq = $this->sequences->next("invoice_number:{$branchCode}");

        return 'INV-'.$branchCode.'-'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Record an offline payment against an issued invoice and post it to the ledger.
     *
     * The balance is checked inside a row lock on the invoice, so two collectors
     * cannot both take the last outstanding paisa. Paying the balance in full
     * settles the invoice; anything less leaves it issued with a smaller balance.
     * An overpayment is refused rather than silently accepted as credit, and the
     * collector's reference is required (FR-FIN-05, FR-FIN-11).
     *
     * A gateway payment has no collector but does have a transaction id; passing
     * it makes this call idempotent, so a retried callback returns the payment it
     * already made instead of crediting the money twice (FR-FIN-06).
     */
    public function recordPayment(
        Invoice $invoice,
        int $amountPaisa,
        PaymentMethod $method,
        ?Model $collector = null,
        ?CarbonInterface $paidAt = null,
        ?string $reference = null,
        ?string $gatewayTxnId = null,
    ): Payment {
        if ($amountPaisa <= 0) {
            throw new \InvalidArgumentException('A payment must be greater than zero.');
        }

        // The column is NOT NULL and every collection must be traceable, so an
        // empty reference is refused here rather than reaching the database.
        $reference = trim((string) $reference);

        if ($reference === '') {
            throw new \InvalidArgumentException('A payment must have a reference.');
        }

        if (mb_strlen($reference) > 120) {
            throw new \InvalidArgumentException('A payment reference cannot be longer than 120 characters.');
        }

        if ($gatewayTxnId !== null) {
            // @allow-cross-branch: a callback arrives without a branch context.
            $existing = Payment::withoutBranchScope(fn (): ?Payment => Payment::query()
                ->where('gateway_txn_id', $gatewayTxnId)
                ->first());

            if ($existing !== null) {
                return $existing;
            }
        }

        $paidAt ??= now();

        return DB::transaction(function () use ($invoice, $amountPaisa, $method, $collector, $paidAt, $reference, $gatewayTxnId): Payment {
            // @allow-cross-branch: the invoice is addressed by primary key after its policy check.
            $locked = Invoice::withoutBranchScope(fn (): Invoice => Invoice::query()
                ->lockForUpdate()
                ->findOrFail($invoice->getKey()));

            if ($locked->status !== InvoiceStatus::Issued) {
                throw new \InvalidArgumentException('Only an issued invoice can take a payment.');
            }

            $outstanding = $locked->amount_paisa - $locked->paidPaisa();

            if ($amountPaisa > $outstanding) {
                throw new \InvalidArgumentException('A payment cannot exceed the outstanding balance.');
            }

            $payment = Payment::create([
                'invoice_id' => $locked->getKey(),
                'branch_id' => $locked->branch_id,
                'method' => $method,
                'amount_paisa' => $amountPaisa,
                'paid_at' => $paidAt,
                'reference' => $reference,
                'gateway_txn_id' => $gatewayTxnId,
                'recorded_by' => $collector?->getKey(),
            ]);

            // Money in is revenue credited; a refund would later debit this account.
            LedgerEntry::create([
                'entry_date' => $paidAt->toDateString(),
                'account' => LedgerAccount::FeeRevenue,
                'debit_paisa' => 0,
                'credit_paisa' => $amountPaisa,
                'reference_type' => $payment->getMorphClass(),
                'reference_id' => $payment->getKey(),
            ]);

            if ($amountPaisa === $outstanding) {
                $locked->forceFill(['status' => InvoiceStatus::Paid])->save();
            }

            return $payment;
        });
    }

    /**
     * Issue the numbered receipt for a payment, idempotently.
     *
     * The number comes from the platform sequence per branch per year, so it is
     * unique, sequential and never reused (FR-FIN-07). The PDF is rendered once
     * and stored as a private file; asking twice returns the receipt that already
     * exists rather than a second document, because a payment is receipted once.
     */
    public function issueReceiptFor(Payment $payment, ?CarbonInterface $issuedAt = null): Receipt
    {
        // @allow-cross-branch: the receipt is addressed by its payment, already authorized by the caller.
        $existing = Receipt::withoutBranchScope(fn (): ?Receipt => Receipt::query()
            ->where('payment_id', $payment->getKey())
            ->first());

        if ($existing !== null) {
            return $existing;
        }

        $issuedAt ??= now();

        return DB::transaction(function () use ($payment, $issuedAt): Receipt {
            $payment->loadMissing('invoice.branch');

            $branchCode = $payment->invoice->branch->code;
            $sequence = $this->sequences->next("receipt_number:{$branchCode}:{$issuedAt->year}");

            $receipt = Receipt::create([
                'number' => 'RCPT-'.$branchCode.'-'.$issuedAt->year.'-'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT),
                'payment_id' => $payment->getKey(),
                'branch_id' => $payment->branch_id,
                'issued_at' => $issuedAt->toDateString(),
            ]);

            $file = $this->storeReceiptPdf($receipt, $this->receipts->render($receipt));

            $receipt->forceFill(['pdf_file_id' => $file->getKey()])->save();

            return $receipt->fresh(['payment', 'pdfFile']);
        });
    }

    /**
     * Store the rendered document and record its metadata, mirroring every other
     * private file in the platform: the bytes live on a disk, the row holds the key.
     */
    private function storeReceiptPdf(Receipt $receipt, string $pdf): File
    {
        $disk = (string) config('institute.documents_disk', 'local');
        $key = 'receipts/'.$receipt->branch_id.'/'.$receipt->number.'.pdf';

        Storage::disk($disk)->put($key, $pdf);

        /** @var File $file */
        $file = File::query()->create([
            'disk' => $disk,
            'key' => $key,
            'original_name' => $receipt->number.'.pdf',
            'mime' => 'application/pdf',
            'size' => strlen($pdf),
            'checksum' => hash('sha256', $pdf),
            'visibility' => 'private',
            'uploaded_by' => auth()->id(),
            'attachable_type' => $receipt->getMorphClass(),
            'attachable_id' => $receipt->getKey(),
        ]);

        return $file;
    }

    /** @return Collection<int, Invoice> */
    public function outstandingFor(Enrollment $enrollment): Collection
    {
        return Invoice::where('enrollment_id', $enrollment->getKey())
            ->whereNotIn('status', [InvoiceStatus::Paid->value, InvoiceStatus::Void->value])
            ->get();
    }

    private function assignmentForEnrollment(int $enrollmentId): FeeAssignment
    {
        $assignment = FeeAssignment::withoutBranchScope(fn () => FeeAssignment::query()
            ->where('enrollment_id', $enrollmentId)
            ->first());

        if ($assignment === null) {
            throw new \RuntimeException('No fee assignment exists for this enrollment.');
        }

        return $assignment;
    }

    /**
     * Resolve a discount's approved paisa amount.
     *
     * A fixed discount is taken as-is. A percentage discount is computed against the
     * base and rounded half-up to the paisa; the result is stored so it never drifts
     * (ADR-011).
     */
    private function resolvedDiscountAmount(Discount $discount, int $basePaisa): int
    {
        if ($discount->isFixed()) {
            return min($discount->amount(), $basePaisa);
        }

        // value_paisa stores the percentage in paisa (e.g. 1000 == 10.00%).
        $percent = $discount->amount() / 100;

        return (int) Money::fromPaisa($basePaisa)
            ->percentage((string) $percent)
            ->toPaisa();
    }

    private function addLinesFor(Invoice $invoice, FeeAssignment $assignment): void
    {
        $structure = $assignment->feeStructure;
        $payable = $assignment->payable_paisa;

        if ($structure !== null && ! empty($structure->components)) {
            $remaining = $payable;

            foreach ($structure->components as $component) {
                $amount = (int) ($component['amount_paisa'] ?? 0);
                $lineTotal = min($amount, $remaining);

                InvoiceLine::create([
                    'invoice_id' => $invoice->getKey(),
                    'description' => $component['name'] ?? 'Fee component',
                    'quantity' => 1,
                    'unit_paisa' => $lineTotal,
                    'total_paisa' => $lineTotal,
                ]);

                $remaining -= $lineTotal;
            }

            // If the structure components did not fully consume the payable amount
            // (for example because a discount reduced it below the structure total),
            // close the gap with a balance line so the lines always sum to the
            // invoice total (ADR-013).
            if ($remaining > 0) {
                InvoiceLine::create([
                    'invoice_id' => $invoice->getKey(),
                    'description' => 'Course fee balance',
                    'quantity' => 1,
                    'unit_paisa' => $remaining,
                    'total_paisa' => $remaining,
                ]);
            }

            return;
        }

        InvoiceLine::create([
            'invoice_id' => $invoice->getKey(),
            'description' => 'Course fee',
            'quantity' => 1,
            'unit_paisa' => $payable,
            'total_paisa' => $payable,
        ]);
    }

    private function ensureIssued(
        Invoice $invoice,
        bool $issue,
        ?CarbonInterface $issuedAt,
        ?CarbonInterface $dueDate,
        FeeAssignment $assignment,
    ): Invoice {
        // Only a draft may still change. Anything else (issued, paid, void) is a
        // committed record and is returned as it stands.
        if (! $issue || $invoice->status !== InvoiceStatus::Draft) {
            return $invoice->fresh(self::REFRESH_RELATIONS);
        }

        $issuedAt ??= now();
        $dueDate ??= now()->addDays(30);

        return DB::transaction(function () use ($invoice, $issuedAt, $dueDate, $assignment): Invoice {
            // A draft was priced when it was created and the fee assignment may
            // have moved since (for example a discount was approved). Rebuild the
            // lines from the assignment now, so the issued total is the payable
            // amount and still equals the sum of the lines.
            $invoice->lines()->delete();
            $this->addLinesFor($invoice, $assignment);

            $invoice->forceFill([
                'issued_at' => $issuedAt->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'amount_paisa' => $assignment->payable_paisa,
                'status' => InvoiceStatus::Issued,
                'number' => $invoice->number ?? $this->numberForEnrollment($invoice->enrollment),
            ])->save();

            return $invoice->fresh(self::REFRESH_RELATIONS);
        });
    }
}
