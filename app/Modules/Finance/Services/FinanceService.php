<?php

declare(strict_types=1);

namespace App\Modules\Finance\Services;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Finance\Enums\DiscountStatus;
use App\Modules\Finance\Enums\InstallmentStatus;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Enums\LedgerAccount;
use App\Modules\Finance\Enums\PaymentMethod;
use App\Modules\Finance\Enums\RefundStatus;
use App\Modules\Finance\Models\Discount;
use App\Modules\Finance\Models\FeeAssignment;
use App\Modules\Finance\Models\Installment;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\InvoiceLine;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Finance\Models\Refund;
use App\Modules\Finance\Notifications\ReceiptIssuedNotification;
use App\Modules\Finance\Support\InstallmentAging;
use App\Modules\Finance\Support\InstallmentSchedule;
use App\Modules\Platform\Models\File;
use App\Modules\Platform\Models\NotificationDelivery;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\SequenceAllocator;
use App\Modules\Platform\Services\Settings;
use App\Modules\Students\Models\Student;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class FinanceService
{
    private const REFRESH_RELATIONS = ['lines', 'installments', 'feeAssignment', 'branch', 'enrollment.branch'];

    public function __construct(
        private readonly SequenceAllocator $sequences,
        private readonly ReceiptPdf $receipts,
    ) {}

    public function assignFeeFor(Enrollment $enrollment): FeeAssignment
    {
        return DB::transaction(function () use ($enrollment): FeeAssignment {
            $enrollment = Enrollment::query()->lockForUpdate()->findOrFail($enrollment->getKey());
            $existing = FeeAssignment::query()
                ->where('enrollment_id', $enrollment->getKey())
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $base = $enrollment->fee_paisa;
            $feeStructure = $enrollment->feeStructure;

            return FeeAssignment::create([
                'enrollment_id' => $enrollment->getKey(),
                'fee_structure_id' => $feeStructure?->getKey(),
                'base_paisa' => $base,
                'discount_paisa' => 0,
                'payable_paisa' => $base,
                'plan' => ['key' => 'full'],
            ]);
        });
    }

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

    public function generateInvoice(
        Enrollment $enrollment,
        bool $issue = true,
        ?CarbonInterface $issuedAt = null,
        ?CarbonInterface $dueDate = null,
        string $planKey = 'full',
        ?int $installmentCount = null,
    ): Invoice {
        $assignment = $this->assignmentForEnrollment($enrollment->getKey());

        $existing = Invoice::withoutBranchScope(fn () => Invoice::query()
            ->where('enrollment_id', $enrollment->getKey())
            ->where('plan_key', $planKey)
            ->first());

        if ($existing !== null) {
            // An issued invoice already has its schedule; regenerating must not
            // re-split it any more than it may re-price it.
            return $this->ensureIssued($existing, $issue, $issuedAt, $dueDate, $assignment);
        }

        if ($installmentCount !== null) {
            $assignment = $this->rememberInstallmentPlan($assignment, $installmentCount);
        }

        return DB::transaction(function () use ($enrollment, $assignment, $issue, $issuedAt, $dueDate, $planKey): Invoice {
            $number = $issue ? $this->numberForEnrollment($enrollment) : null;

            $issueDate = $issuedAt instanceof CarbonInterface ? $issuedAt->copy() : now();
            $firstDue = $dueDate instanceof CarbonInterface
                ? $dueDate->copy()
                : $issueDate->copy()->addDays(InstallmentSchedule::DEFAULT_INTERVAL_DAYS);

            // A draft invoice has no schedule yet: it is not owed, so nothing can
            // fall due. The schedule is built when it is issued.
            $schedule = $issue
                ? InstallmentSchedule::split(
                    $assignment->payable_paisa,
                    $assignment->installmentCount(),
                    $firstDue,
                    $assignment->intervalDays(),
                )
                : [];

            $invoice = Invoice::create([
                'branch_id' => $enrollment->branch_id,
                'enrollment_id' => $enrollment->getKey(),
                'number' => $number,
                'issued_at' => $issueDate->toDateString(),
                // The invoice's own due date is the final installment's date: it
                // is when the whole balance must be settled.
                'due_date' => $this->finalDueDate($schedule, $firstDue),
                'amount_paisa' => $assignment->payable_paisa,
                'status' => $issue ? InvoiceStatus::Issued : InvoiceStatus::Draft,
                'plan_key' => $planKey,
            ]);

            $this->addLinesFor($invoice, $assignment);
            $this->addInstallmentsFor($invoice, $schedule);

            return $invoice->fresh(self::REFRESH_RELATIONS);
        });
    }

    /**
     * Persist the chosen plan on the assignment before the schedule is built, so
     * a draft that is issued later reproduces the same split.
     */
    private function rememberInstallmentPlan(FeeAssignment $assignment, int $installmentCount): FeeAssignment
    {
        $assignment->forceFill([
            'plan' => $assignment->planWith($installmentCount),
        ])->save();

        return $assignment;
    }

    /** @param list<array{sequence: int, due_date: string, amount_paisa: int}> $schedule */
    private function finalDueDate(array $schedule, CarbonInterface $fallback): string
    {
        return $schedule === [] ? $fallback->toDateString() : $schedule[count($schedule) - 1]['due_date'];
    }

    /** @param list<array{sequence: int, due_date: string, amount_paisa: int}> $schedule */
    private function addInstallmentsFor(Invoice $invoice, array $schedule): void
    {
        foreach ($schedule as $row) {
            Installment::create([
                'invoice_id' => $invoice->getKey(),
                'sequence' => $row['sequence'],
                'due_date' => $row['due_date'],
                'amount_paisa' => $row['amount_paisa'],
                'paid_paisa' => 0,
                'status' => InstallmentStatus::Pending,
            ]);
        }
    }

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

        $reference = trim((string) $reference);

        if ($reference === '') {
            throw new \InvalidArgumentException('A payment must have a reference.');
        }

        if (mb_strlen($reference) > 120) {
            throw new \InvalidArgumentException('A payment reference cannot be longer than 120 characters.');
        }

        if ($gatewayTxnId !== null) {
            $existing = Payment::withoutBranchScope(fn (): ?Payment => Payment::query()
                ->where('gateway_txn_id', $gatewayTxnId)
                ->first());

            if ($existing !== null) {
                if ($existing->invoice_id !== $invoice->getKey() || $existing->amount_paisa !== $amountPaisa
                    || $existing->method !== $method) {
                    throw new \InvalidArgumentException('Gateway transaction does not match the previous payment.');
                }

                return $existing;
            }
        }

        $paidAt ??= now();

        return DB::transaction(function () use ($invoice, $amountPaisa, $method, $collector, $paidAt, $reference, $gatewayTxnId): Payment {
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

            LedgerEntry::create([
                'entry_date' => $paidAt->toDateString(),
                'account' => LedgerAccount::FeeRevenue,
                'debit_paisa' => 0,
                'credit_paisa' => $amountPaisa,
                'reference_type' => $payment->getMorphClass(),
                'reference_id' => $payment->getKey(),
            ]);

            // The schedule is settled in order, so "how much of installment 2 is
            // still owed" stays answerable without replaying payments.
            $this->applyToInstallments($locked, $amountPaisa);

            if ($amountPaisa === $outstanding) {
                $locked->forceFill(['status' => InvoiceStatus::Paid])->save();
            }

            return $payment;
        });
    }

    /**
     * Settle the invoice's installments from the earliest one, splitting a partial
     * payment across the boundary where needed. An invoice issued before
     * scheduling existed has no rows, so there is nothing to allocate.
     */
    private function applyToInstallments(Invoice $invoice, int $amountPaisa): void
    {
        if ($amountPaisa <= 0) {
            return;
        }

        $remaining = $amountPaisa;

        $installments = Installment::query()
            ->where('invoice_id', $invoice->getKey())
            ->orderBy('sequence')
            ->lockForUpdate()
            ->get();

        foreach ($installments as $installment) {
            if ($remaining <= 0) {
                break;
            }

            $open = $installment->amount_paisa - $installment->paid_paisa;

            if ($open <= 0) {
                continue;
            }

            $applied = min($open, $remaining);
            $paid = $installment->paid_paisa + $applied;

            $installment->forceFill([
                'paid_paisa' => $paid,
                'status' => $paid >= $installment->amount_paisa
                    ? InstallmentStatus::Paid
                    : InstallmentStatus::Partial,
            ])->save();

            $remaining -= $applied;
        }
    }

    /**
     * Request a refund against a recorded payment (FR-FIN-08, DATA_MODEL.md §3.5).
     *
     * The refund is stored as `requested`; it posts nothing to the ledger.
     * The amount cannot exceed the invoice's net paid amount (total paid minus
     * any already-approved refunds). Pending refunds on the same payment are
     * refused. Requester needs `finance.refund.request` permission.
     */
    public function requestRefund(Payment $payment, int $amountPaisa, string $reason, User $requester): Refund
    {
        if ($amountPaisa <= 0) {
            throw new \InvalidArgumentException('Refund amount must be greater than zero.');
        }

        return DB::transaction(function () use ($payment, $amountPaisa, $reason, $requester): Refund {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($payment->invoice_id);

            if ($invoice->status !== InvoiceStatus::Paid && ! ($invoice->isIssued() && $invoice->refundsSumPaisa() > 0)) {
                throw new \InvalidArgumentException('Only a paid invoice can be refunded.');
            }

            // paidPaisa() is already net of approved refunds; subtracting them a
            // second time would refuse a refund that is still within what is owed.
            $outstanding = min($invoice->paidPaisa(), $this->refundablePaisa($payment));

            if ($amountPaisa > $outstanding) {
                throw new \InvalidArgumentException("Refund amount ({$amountPaisa}) exceeds the net paid amount ({$outstanding}).");
            }

            // One pending refund per payment.
            $existingPending = Refund::where('payment_id', $payment->getKey())
                ->where('status', RefundStatus::Requested)
                ->first();

            if ($existingPending !== null) {
                throw new \InvalidArgumentException('A pending refund already exists for this payment.');
            }

            if (! $requester->can('finance.refund.request')) {
                throw new AuthorizationException('Insufficient permission to request a refund.');
            }

            if (! $this->withinBranch($requester, $invoice)) {
                throw new AuthorizationException('Requester must belong to the invoice\'s branch.');
            }

            return Refund::create([
                'payment_id' => $payment->getKey(),
                'branch_id' => $invoice->branch_id,
                'amount_paisa' => $amountPaisa,
                'reason' => $reason,
                'status' => RefundStatus::Requested,
                'requested_by' => $requester->getKey(),
            ]);
        });
    }

    private function refundablePaisa(Payment $payment): int
    {
        $returned = Refund::query()->where('payment_id', $payment->id)
            ->where('status', RefundStatus::Approved)->sum('amount_paisa');

        return $payment->amount_paisa - (int) $returned;
    }

    /**
     * Approve a refund (FR-FIN-08, DATA_MODEL.md §3.5).
     *
     * The second person posts two ledger entries (fee_revenue debit + refund
     * credit) and issues a `CR-` credit receipt. Only the approver may approve.
     * Requester cannot approve their own refund. Approver needs
     * `finance.refund.approve` permission.
     */
    public function approveRefund(Refund $refund, User $approver): Refund
    {
        if ($refund->status !== RefundStatus::Requested) {
            throw new \InvalidArgumentException('Only a requested refund can be approved.');
        }

        if ($refund->approved_by !== null) {
            throw new \InvalidArgumentException('This refund has already been approved.');
        }

        if (! $approver->can('finance.refund.approve')) {
            throw new AuthorizationException('Insufficient permission to approve a refund.');
        }

        if (! $this->withinBranch($approver, $refund)) {
            throw new AuthorizationException('Approver must belong to the refund\'s branch.');
        }

        if ($approver->id === $refund->requested_by) {
            throw new AuthorizationException('The requester must not approve their own refund.');
        }

        return DB::transaction(function () use ($refund, $approver): Refund {
            $refund = Refund::query()->lockForUpdate()->findOrFail($refund->getKey());
            if ($refund->status !== RefundStatus::Requested || $refund->approved_by !== null) {
                throw new \InvalidArgumentException('The refund has already been decided.');
            }
            if (! $this->withinBranch($approver, $refund) || $approver->id === $refund->requested_by) {
                throw new AuthorizationException('A different authorized approver is required.');
            }
            $payment = Payment::query()->lockForUpdate()->findOrFail($refund->payment_id);
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($payment->invoice_id);
            if ($invoice->status === InvoiceStatus::Void || $refund->amount_paisa > min($invoice->paidPaisa(), $this->refundablePaisa($payment))) {
                throw new \InvalidArgumentException('The refund exceeds the amount available.');
            }

            $refund->forceFill([
                'status' => RefundStatus::Approved,
                'approved_by' => $approver->getKey(),
                'processed_at' => now(),
            ])->save();

            // Post reversal: fee_revenue debited, refund credited.
            LedgerEntry::create([
                'entry_date' => now()->toDateString(),
                'account' => LedgerAccount::FeeRevenue,
                'debit_paisa' => $refund->amount_paisa,
                'credit_paisa' => 0,
                'reference_type' => $refund->getMorphClass(),
                'reference_id' => $refund->getKey(),
            ]);

            LedgerEntry::create([
                'entry_date' => now()->toDateString(),
                'account' => LedgerAccount::Refund,
                'debit_paisa' => 0,
                'credit_paisa' => $refund->amount_paisa,
                'reference_type' => $refund->getMorphClass(),
                'reference_id' => $refund->getKey(),
            ]);

            // Issue credit receipt.
            $this->createCreditReceipt($refund);

            // Keep the earliest due installments funded first, just as payments do.
            $remaining = $refund->amount_paisa;
            $schedule = Installment::query()->where('invoice_id', $invoice->id)
                ->orderByDesc('sequence')->lockForUpdate()->get();
            foreach ($schedule as $installment) {
                $released = min($remaining, $installment->paid_paisa);
                if ($released === 0) {
                    continue;
                }
                $paid = $installment->paid_paisa - $released;
                $installment->update([
                    'paid_paisa' => $paid,
                    'status' => $paid > 0 ? InstallmentStatus::Partial : InstallmentStatus::Pending,
                    'reminded_at' => null,
                ]);
                $remaining -= $released;
                if ($remaining === 0) {
                    break;
                }
            }
            if ($remaining > 0 && $schedule->isNotEmpty()) {
                throw new \LogicException('Installment totals do not match the recorded payments.');
            }

            $invoice->forceFill([
                'status' => InvoiceStatus::Issued,
            ])->save();

            return $refund->fresh();
        });
    }

    /**
     * Create a credit receipt for an approved refund.
     *
     * A credit note is a document the student receives, so it gets the same
     * treatment as a payment receipt: a number, a rendered PDF and a stored file
     * row. Without the file the record said a receipt existed while there was
     * nothing to hand out.
     */
    private function createCreditReceipt(Refund $refund): Receipt
    {
        $payment = $refund->payment->loadMissing('branch');
        $invoice = $payment->invoice->loadMissing('branch');

        $branchCode = $invoice->branch->code;
        $sequence = $this->sequences->next("receipt_number:{$branchCode}:{$invoice->issued_at->year}");

        $receipt = Receipt::create([
            'number' => 'CR-'.$branchCode.'-'.$invoice->issued_at->year.'-'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT),
            'payment_id' => $refund->payment_id,
            'branch_id' => $invoice->branch_id,
            'refund_id' => $refund->getKey(),
            'issued_at' => $invoice->issued_at,
        ]);

        $file = $this->storeReceiptPdf($receipt, $this->receipts->render($receipt));

        $receipt->forceFill(['pdf_file_id' => $file->getKey()])->save();

        return $receipt->fresh(['pdfFile']);
    }

    /**
     * Reject a refund (FR-FIN-08, DATA_MODEL.md §3.5).
     *
     * Posts nothing to the ledger. The refund status becomes `rejected`.
     * The approver's ID is recorded; the payment is unblocked for a new request.
     */
    public function rejectRefund(Refund $refund, User $approver): Refund
    {
        if ($refund->status === RefundStatus::Approved) {
            throw new \InvalidArgumentException('An approved refund must not be rejected.');
        }

        if (! $approver->can('finance.refund.approve')) {
            throw new AuthorizationException('Insufficient permission to reject a refund.');
        }

        if (! $this->withinBranch($approver, $refund)) {
            throw new AuthorizationException('Approver must belong to the refund\'s branch.');
        }

        return DB::transaction(function () use ($refund, $approver): Refund {
            $refund = Refund::query()->lockForUpdate()->findOrFail($refund->getKey());
            if ($refund->status !== RefundStatus::Requested) {
                throw new \InvalidArgumentException('The refund has already been decided.');
            }
            $refund->forceFill([
                'status' => RefundStatus::Rejected,
                'approved_by' => $approver->getKey(),
            ])->save();

            return $refund->fresh();
        });
    }

    /**
     * Ledger reconciliation report for a date range (FR-RPT-04, DATA_MODEL.md §3.5).
     *
     * Returns totals per account, plus collections, refunds, and net revenue.
     * The ledger totals must equal the source-of-truth totals for the same filter.
     *
     * @return array{accounts: array<string, array{debit: int, credit: int}>, collections: int, refunds: int, net_revenue: int}
     */
    public function ledgerReport(?CarbonInterface $from = null, ?CarbonInterface $to = null, ?int $branchId = null): array
    {
        $from ??= now()->subDays(30)->startOfDay();
        $to ??= now()->endOfDay();

        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        // `ledger_entries` carries no branch of its own: a row belongs to the
        // branch of the payment or refund it references, so a one-branch report
        // has to filter through those tables. Passing a `$branchId` used to be
        // silently ignored (the page supplied a third argument the signature did
        // not take), which is how one branch's figures ended up in another's
        // report.
        $scopedToBranch = function ($query) use ($branchId): void {
            if ($branchId === null) {
                return;
            }

            $query->where(function ($entries) use ($branchId): void {
                $entries
                    ->where(function ($payments) use ($branchId): void {
                        $payments->where('reference_type', (new Payment)->getMorphClass())
                            ->whereIn('reference_id', DB::table('payments')->where('branch_id', $branchId)->select('id'));
                    })
                    ->orWhere(function ($refunds) use ($branchId): void {
                        $refunds->where('reference_type', (new Refund)->getMorphClass())
                            ->whereIn('reference_id', DB::table('refunds')->where('branch_id', $branchId)->select('id'));
                    });
            });
        };

        // --- Ledger totals per account ---
        $accounts = [];

        foreach (LedgerAccount::cases() as $account) {
            $acct = $account->value;

            $credits = DB::table('ledger_entries')
                ->where('account', $acct)
                ->whereDate('entry_date', '>=', $fromDate)
                ->whereDate('entry_date', '<=', $toDate);
            $scopedToBranch($credits);

            $debits = DB::table('ledger_entries')
                ->where('account', $acct)
                ->whereDate('entry_date', '>=', $fromDate)
                ->whereDate('entry_date', '<=', $toDate);
            $scopedToBranch($debits);

            $accounts[$acct] = [
                'debit' => (int) $debits->sum('debit_paisa'),
                'credit' => (int) $credits->sum('credit_paisa'),
            ];
        }

        // --- Source totals ---
        // Every payment taken against an invoice that was not voided is money
        // collected. The filter used to exclude *paid* invoices as well, which is
        // exactly the case a settled invoice is in, so collections read zero.
        $sourceCredits = DB::table('payments')
            ->whereNotNull('paid_at')
            ->whereIn('invoice_id', DB::table('invoices')->where('status', '!=', InvoiceStatus::Void->value)->select('id'))
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->whereDate('paid_at', '>=', $fromDate)
            ->whereDate('paid_at', '<=', $toDate)
            ->sum('amount_paisa');

        // Approved refunds debit revenue and credit the refund account.
        $sourceRefunds = DB::table('refunds')
            ->where('status', RefundStatus::Approved->value)
            ->whereNotNull('processed_at')
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->whereDate('processed_at', '>=', $fromDate)
            ->whereDate('processed_at', '<=', $toDate)
            ->sum('amount_paisa');

        return [
            'accounts' => $accounts,
            'collections' => (int) $sourceCredits,
            'refunds' => (int) $sourceRefunds,
            'net_revenue' => (int) $sourceCredits - (int) $sourceRefunds,
        ];
    }

    /** @return array{buckets:array<string,array{count:int,amount_paisa:int}>,total:array{count:int,amount_paisa:int},ledger_balance:int,mismatches:int} */
    public function outstandingReport(int $branchId, CarbonInterface $today, ?int $course, ?int $batch): array
    {
        return InstallmentAging::forBranch($branchId, $today, $course, $batch);
    }

    /**
     * Aging report for an enrollment (FR-RPT-02).
     *
     * Returns the outstanding amount per age bucket, keyed `current`, `1-30`,
     * `31-60`, `61-90`, `90+`. The buckets *are* the report, so they are returned
     * directly: the previous `['outstanding' => …, 'buckets' => …]` wrapper made
     * callers summing the report add an array to an int.
     *
     * A refunded invoice counts as owed again at the refunded amount.
     *
     * @return array<string, int>
     */
    public function agingReport(Enrollment $enrollment): array
    {
        $buckets = [
            'current' => 0,
            '1-30' => 0,
            '31-60' => 0,
            '61-90' => 0,
            '90+' => 0,
        ];

        $invoices = Invoice::query()->where('enrollment_id', $enrollment->getKey())
            ->where('status', InvoiceStatus::Issued)->with('installments')->get();

        foreach ($invoices as $invoice) {
            if ($invoice->installments->isEmpty()) {
                $buckets[InstallmentAging::bucketFor($invoice->due_date->toDateString(), now())] += $invoice->outstanding()->toPaisa();

                continue;
            }
            foreach ($invoice->installments as $installment) {
                $key = InstallmentAging::bucketFor($installment->due_date->toDateString(), now());
                $buckets[$key] += max(0, $installment->amount_paisa - $installment->paid_paisa);
            }
        }

        return $buckets;
    }

    /**
     * Check whether a user belongs to the same branch as the given invoice or refund.
     */
    private function withinBranch(Model $user, Invoice|Refund $target): bool
    {
        $branchId = $target->branch_id;
        $userBranch = $user->branch_id ?? null;

        if ($userBranch === null || $branchId === null) {
            return true;
        }

        return (string) $userBranch === (string) $branchId;
    }

    public function issueReceiptFor(Payment $payment, ?CarbonInterface $issuedAt = null): Receipt
    {
        $existing = Receipt::withoutBranchScope(fn (): ?Receipt => Receipt::query()
            ->where('payment_id', $payment->getKey())
            ->whereNull('refund_id')
            ->first());

        $receipt = $existing ?? $this->createReceipt($payment, $issuedAt);

        // Outside the transaction, so a transport failure cannot roll back the
        // receipt that has just been issued.
        $this->deliverReceiptPdfEmailToStudent($receipt);

        return $receipt;
    }

    private function createReceipt(Payment $payment, ?CarbonInterface $issuedAt): Receipt
    {
        $issuedAt ??= now();

        return DB::transaction(function () use ($payment, $issuedAt): Receipt {
            $payment->loadMissing('branch');

            $branchCode = $payment->branch->code;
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

    private function deliverReceiptPdfEmailToStudent(Receipt $receipt): void
    {
        $student = $receipt->payment?->invoice?->enrollment?->student;

        if (! ($student instanceof Student) || trim((string) ($student->email ?? '')) === '') {
            return;
        }

        // One statement flips `emailed_at`, so a second call arriving at the same
        // moment finds it set and leaves the sending to this one.
        // @allow-cross-branch: the receipt is identified by its own key.
        $claimed = Receipt::withoutBranchScope(fn (): int => Receipt::query()
            ->whereKey($receipt->getKey())
            ->whereNull('emailed_at')
            ->update(['emailed_at' => now()]));

        if ($claimed === 0) {
            return;
        }

        try {
            Notification::send($student, new ReceiptIssuedNotification($receipt));
        } catch (Throwable $exception) {
            // Nothing was delivered, so the marker must not keep the retry away.
            // @allow-cross-branch: the receipt is identified by its own key.
            Receipt::withoutBranchScope(fn (): int => Receipt::query()
                ->whereKey($receipt->getKey())
                ->update(['emailed_at' => null]));

            throw $exception;
        }

        NotificationDelivery::query()->create([
            'kind' => 'receipt_email',
            'recipient' => $student->email,
            'status' => 'sent',
            'sent_at' => now(),
        ]);
    }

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
            ->where('status', InvoiceStatus::Issued)
            ->with('installments')
            ->get();
    }

    /** Total money still owed on an enrollment, in paisa. */
    public function outstandingPaisaFor(Enrollment $enrollment): int
    {
        $total = 0;

        foreach ($this->outstandingFor($enrollment) as $invoice) {
            if ($invoice->installments->isEmpty()) {
                $total += $invoice->outstanding()->toPaisa();

                continue;
            }
            foreach ($invoice->installments as $installment) {
                $total += max(0, $installment->amount_paisa - $installment->paid_paisa);
            }
        }

        return $total;
    }

    /** Only unpaid installments beyond the local grace period suspend an existing course. */
    public function lateForLearning(Enrollment $entry): bool
    {
        $grace = app(Settings::class)->feeGraceDaysFor($entry->branch_id);
        $cutoff = today($entry->branch->timezone)->subDays($grace)->toDateString();

        return Installment::query()->whereHas('invoice', fn ($q) => $q
            ->where('branch_id', $entry->branch_id)->where('enrollment_id', $entry->id)
            ->where('status', InvoiceStatus::Issued))
            ->whereColumn('paid_paisa', '<', 'amount_paisa')->where('due_date', '<', $cutoff)->exists();
    }

    /** Called inside the certificate transaction. An unbilled course is not evidence of payment. */
    public function clearedForCertificate(Enrollment $enrollment): bool
    {
        $invoices = Invoice::query()->where('enrollment_id', $enrollment->id)
            ->where('branch_id', $enrollment->branch_id)->where('status', '!=', InvoiceStatus::Void)
            ->orderBy('id')->lockForUpdate()->get();
        if ($invoices->isEmpty()) {
            return $enrollment->fee_paisa === 0;
        }
        $assignment = FeeAssignment::query()->where('enrollment_id', $enrollment->id)->first();
        if (! $assignment || $invoices->sum('amount_paisa') < $assignment->payable_paisa) {
            return false;
        }

        return $invoices->every(fn (Invoice $invoice): bool => $invoice->status === InvoiceStatus::Paid
            && $invoice->outstanding()->isZero());
    }

    private function assignmentForEnrollment(int $enrollmentId): FeeAssignment
    {
        $assignment = FeeAssignment::query()
            ->where('enrollment_id', $enrollmentId)
            ->first();

        if ($assignment === null) {
            throw new \RuntimeException('No fee assignment exists for this enrollment.');
        }

        return $assignment;
    }

    private function resolvedDiscountAmount(Discount $discount, int $basePaisa): int
    {
        if ($discount->isFixed()) {
            return min($discount->amount(), $basePaisa);
        }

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
        if (! $issue || $invoice->status !== InvoiceStatus::Draft) {
            return $invoice->fresh(self::REFRESH_RELATIONS);
        }

        $issuedAt ??= now();
        $firstDue = $dueDate?->copy() ?? $issuedAt->copy()->addDays(InstallmentSchedule::DEFAULT_INTERVAL_DAYS);

        return DB::transaction(function () use ($invoice, $issuedAt, $firstDue, $assignment): Invoice {
            $invoice->lines()->delete();
            // A draft carries no schedule (nothing is owed yet), but clear any
            // half-built rows so issuing cannot leave a stale one behind.
            $invoice->installments()->delete();
            $this->addLinesFor($invoice, $assignment);

            $schedule = InstallmentSchedule::split(
                $assignment->payable_paisa,
                $assignment->installmentCount(),
                $firstDue,
                $assignment->intervalDays(),
            );

            $this->addInstallmentsFor($invoice, $schedule);

            $invoice->forceFill([
                'issued_at' => $issuedAt->toDateString(),
                'due_date' => $this->finalDueDate($schedule, $firstDue),
                'amount_paisa' => $assignment->payable_paisa,
                'status' => InvoiceStatus::Issued,
                'number' => $invoice->number ?? $this->numberForEnrollment($invoice->enrollment),
            ])->save();

            return $invoice->fresh(self::REFRESH_RELATIONS);
        });
    }
}
