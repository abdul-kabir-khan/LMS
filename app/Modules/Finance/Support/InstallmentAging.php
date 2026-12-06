<?php

declare(strict_types=1);

namespace App\Modules\Finance\Support;

use App\Modules\Finance\Enums\InstallmentStatus;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Models\Installment;
use Carbon\CarbonInterface;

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
     * @return array{
     *     buckets: array<string, array{count: int, amount_paisa: int}>,
     *     total: array{count: int, amount_paisa: int}
     * }
     */
    public static function forBranch(?int $branchId, CarbonInterface $asOf): array
    {
        $rows = Installment::query()
            ->select('installments.*')
            ->join('invoices', 'invoices.id', '=', 'installments.invoice_id')
            ->whereIn('invoices.status', [InvoiceStatus::Issued->value, InvoiceStatus::Paid->value])
            ->whereColumn('installments.paid_paisa', '<', 'installments.amount_paisa')
            ->where('installments.status', '!=', InstallmentStatus::Paid->value)
            ->when($branchId !== null, fn ($query) => $query->where('invoices.branch_id', $branchId))
            ->get();

        $buckets = [];

        foreach (array_keys(self::BUCKETS) as $key) {
            $buckets[$key] = ['count' => 0, 'amount_paisa' => 0];
        }

        $total = ['count' => 0, 'amount_paisa' => 0];

        foreach ($rows as $row) {
            $outstanding = $row->amount_paisa - $row->paid_paisa;
            $key = self::bucketFor($row->due_date->toDateString(), $asOf);

            $buckets[$key]['count']++;
            $buckets[$key]['amount_paisa'] += $outstanding;

            $total['count']++;
            $total['amount_paisa'] += $outstanding;
        }

        return ['buckets' => $buckets, 'total' => $total];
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
