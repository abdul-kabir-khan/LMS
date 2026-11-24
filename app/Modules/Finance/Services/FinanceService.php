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
use App\Modules\Finance\Notifications\ReceiptIssuedNotification;
use App\Modules\Platform\Models\File;
use App\Modules\Platform\Models\NotificationDelivery;
use App\Modules\Platform\Services\SequenceAllocator;
use App\Modules\Students\Models\Student;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class FinanceService
{
    private const REFRESH_RELATIONS = ['lines', 'feeAssignment', 'branch', 'enrollment.branch'];

    public function __construct(
        private readonly SequenceAllocator $sequences,
        private readonly ReceiptPdf $receipts,
    ) {}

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

            if ($amountPaisa === $outstanding) {
                $locked->forceFill(['status' => InvoiceStatus::Paid])->save();
            }

            return $payment;
        });
    }

    public function issueReceiptFor(Payment $payment, ?CarbonInterface $issuedAt = null): Receipt
    {
        $existing = Receipt::withoutBranchScope(fn (): ?Receipt => Receipt::query()
            ->where('payment_id', $payment->getKey())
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
        $dueDate ??= now()->addDays(30);

        return DB::transaction(function () use ($invoice, $issuedAt, $dueDate, $assignment): Invoice {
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
