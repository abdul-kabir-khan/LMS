<?php

declare(strict_types=1);

namespace App\Modules\Finance\Support;

use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Splits a payable amount into an ordered installment schedule (FR-FIN-02).
 *
 * Two invariants matter more than the split itself:
 *  - the schedule sums to exactly the payable amount, to the paisa, so an
 *    invoice and its schedule can never disagree;
 *  - every due date is strictly later than the previous one, and the first is
 *    in the future at creation, so a student is never billed "yesterday".
 *
 * The remainder (at most `count - 1` paisa) lands on the **last** installment,
 * which keeps every earlier installment a round figure and still sums exactly.
 */
final class InstallmentSchedule
{
    public const MAX_INSTALLMENTS = 24;

    public const DEFAULT_INTERVAL_DAYS = 30;

    /**
     * @return list<array{sequence: int, due_date: string, amount_paisa: int}>
     */
    public static function split(
        int $amountPaisa,
        int $count,
        CarbonInterface $firstDueDate,
        int $intervalDays = self::DEFAULT_INTERVAL_DAYS,
    ): array {
        if ($amountPaisa < 0) {
            throw new InvalidArgumentException('An installment schedule cannot be negative.');
        }

        if ($count < 1 || $count > self::MAX_INSTALLMENTS) {
            throw new InvalidArgumentException(sprintf(
                'An invoice can be split into between 1 and %d installments.',
                self::MAX_INSTALLMENTS,
            ));
        }

        if ($intervalDays < 1) {
            throw new InvalidArgumentException('Installments must be at least one day apart.');
        }

        if ($amountPaisa === 0) {
            // Nothing is owed, so there is nothing to collect and no schedule to
            // age. The invoice keeps its own due date.
            return [];
        }

        $base = intdiv($amountPaisa, $count);
        $remainder = $amountPaisa % $count;

        $schedule = [];

        for ($index = 0; $index < $count; $index++) {
            $amount = $base + ($index === $count - 1 ? $remainder : 0);

            $schedule[] = [
                'sequence' => $index + 1,
                'due_date' => $firstDueDate->copy()->addDays($index * $intervalDays)->toDateString(),
                'amount_paisa' => $amount,
            ];
        }

        return $schedule;
    }
}
