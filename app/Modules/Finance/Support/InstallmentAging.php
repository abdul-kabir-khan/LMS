<?php

declare(strict_types=1);

namespace App\Modules\Finance\Support;

use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Enums\LedgerAccount;
use App\Modules\Finance\Enums\RefundStatus;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Refund;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Outstanding money grouped by how late it is, computed from the installment
 * schedule rather than from the invoice's single due date.
 *
 * An invoice's `due_date` is the date of its final installment, so an invoice
 * due in three weeks can still be 45 days late on its first installment. Ageing
 * therefore walks the unpaid installment rows.
 *
 * Buckets follow the usual receivables convention: not yet due, then 1-30,
 * 31-60, 61-90 and over 90 days late.
 */
final class InstallmentAging
{
    /** @var array<string, array{from: int, to: int|null}> */
    public const BUCKETS = [
        'current' => ['from' => 0, 'to' => 0],
        '1-30' => ['from' => 1, 'to' => 30],
        '31-60' => ['from' => 31, 'to' => 60],
        '61-90' => ['from' => 61, 'to' => 90],
        '90+' => ['from' => 91, 'to' => null],
    ];

    /**
     * Live balances. The reference date classifies lateness, never rewinds payments.
     * Compare every invoice separately so two opposite errors cannot cancel.
     *
     * @return array{
     *     buckets: array<string, array{count: int, amount_paisa: int}>,
     *     total: array{count: int, amount_paisa: int},
     *     ledger_balance: int, mismatches: int
     * }
     */
    public static function forBranch(?int $branchId, CarbonInterface $asOf, ?int $course = null, ?int $batch = null): array
    {
        $invoices = Invoice::query()
            ->select(['id', 'branch_id', 'amount_paisa', 'due_date'])
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Paid])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($course || $batch, fn ($q) => $q->whereHas('enrollment', fn ($enrollment) => $enrollment
                ->whereColumn('enrollments.branch_id', 'invoices.branch_id')
                ->whereHas('batch', fn ($group) => $group->whereColumn('batches.branch_id', 'invoices.branch_id')
                    ->when($course, fn ($q) => $q->where('course_id', $course))
                    ->when($batch, fn ($q) => $q->whereKey($batch)))))
            ->withSum(['payments as collected' => fn ($q) => $q->whereColumn('payments.branch_id', 'invoices.branch_id')], 'amount_paisa')
            ->withSum(['refunds as returned' => fn ($q) => $q->where('refunds.status', RefundStatus::Approved)
                ->whereColumn('refunds.branch_id', 'invoices.branch_id')
                ->whereColumn('payments.branch_id', 'invoices.branch_id')], 'refunds.amount_paisa');

        // Only the revenue side counts. The corresponding refund account credit
        // would otherwise cancel the reversal. Group before joining installments.
        $payments = DB::table('payments')->select('id as ref', 'invoice_id', 'branch_id')
            ->selectRaw('? as kind', [(new Payment)->getMorphClass()])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId));
        $refunds = DB::table('refunds')->join('payments', 'payments.id', '=', 'refunds.payment_id')
            ->whereColumn('payments.branch_id', 'refunds.branch_id')
            ->select('refunds.id as ref', 'payments.invoice_id', 'refunds.branch_id')
            ->selectRaw('? as kind', [(new Refund)->getMorphClass()])
            ->when($branchId !== null, fn ($q) => $q->where('refunds.branch_id', $branchId));
        $posted = DB::query()->fromSub($payments->unionAll($refunds), 'transactions')
            ->join('ledger_entries as le', fn ($join) => $join->on('le.reference_id', '=', 'transactions.ref')
                ->on('le.reference_type', '=', 'transactions.kind'))
            ->where('le.account', LedgerAccount::FeeRevenue->value)
            ->groupBy('transactions.invoice_id', 'transactions.branch_id')
            ->select('transactions.invoice_id', 'transactions.branch_id')
            ->selectRaw('sum(le.credit_paisa - le.debit_paisa) as net');

        // One statement keeps the schedule, payments and ledger at the same point in time.
        $rows = DB::query()->fromSub($invoices, 'i')
            ->leftJoinSub($posted, 'posted', fn ($join) => $join->on('i.id', '=', 'posted.invoice_id')
                ->on('i.branch_id', '=', 'posted.branch_id'))
            ->leftJoin('installments as s', 's.invoice_id', '=', 'i.id')
            ->select(['i.*', 'posted.net', 's.id as part', 's.due_date as due', 's.amount_paisa as scheduled', 's.paid_paisa'])
            ->orderBy('i.id')->cursor();

        $total = ['count' => 0, 'amount_paisa' => 0];
        $buckets = array_fill_keys(array_keys(self::BUCKETS), $total);
        $ledger = $mismatches = 0;
        $lastId = null;
        $scheduled = $source = $expected = 0;
        foreach ($rows as $row) {
            if ($lastId !== $row->id) {
                if ($lastId !== null && ($scheduled !== $source || $scheduled !== $expected)) {
                    $mismatches++;
                }
                $lastId = $row->id;
                $scheduled = 0;
                $source = (int) $row->amount_paisa - (int) $row->collected + (int) $row->returned;
                $expected = (int) $row->amount_paisa - (int) $row->net;
                $ledger += $expected;
            }
            // Pre-schedule invoices have a single due date and no installment rows.
            $amount = $row->part === null ? $source : (int) $row->scheduled - (int) $row->paid_paisa;
            if ($amount <= 0) {
                continue;
            }
            $scheduled += $amount;
            $key = self::bucketFor($row->due ?? $row->due_date, $asOf);
            $buckets[$key]['count']++;
            $buckets[$key]['amount_paisa'] += $amount;
            $total['count']++;
            $total['amount_paisa'] += $amount;
        }
        if ($lastId !== null && ($scheduled !== $source || $scheduled !== $expected)) {
            $mismatches++;
        }

        return ['buckets' => $buckets, 'total' => $total, 'ledger_balance' => $ledger, 'mismatches' => $mismatches];
    }

    /** The bucket key for a due date, relative to the report date. */
    public static function bucketFor(string $dueDate, CarbonInterface $asOf): string
    {
        $due = new \DateTimeImmutable($dueDate);
        $today = new \DateTimeImmutable($asOf->toDateString());

        // `diff()->days` is absolute, so the direction is decided explicitly:
        // a date that is not yet past is "current", never a negative age.
        $daysLate = $due < $today ? (int) $due->diff($today)->days : 0;

        foreach (self::BUCKETS as $key => $range) {
            if ($daysLate >= $range['from'] && ($range['to'] === null || $daysLate <= $range['to'])) {
                return $key;
            }
        }

        return '90+';
    }
}
