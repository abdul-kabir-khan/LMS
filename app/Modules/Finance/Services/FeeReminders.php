<?php

declare(strict_types=1);

namespace App\Modules\Finance\Services;

use App\Modules\Academics\Notifications\FeeReminderNotification;
use App\Modules\Finance\Enums\InstallmentStatus;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Models\Installment;
use App\Modules\Platform\Models\NotificationDelivery;
use App\Modules\Students\Models\Student;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Sends fee reminders for installments that are due soon or already late.
 *
 * Reminders follow the schedule, not the invoice: a student with a second
 * installment due next week is reminded even though the invoice's final due date
 * is months away. Each installment is reminded at most once (`reminded_at`), so
 * a repeated or retried run cannot send the same reminder twice.
 */
final class FeeReminders
{
    /**
     * @return array{students: int, installments: int, amount_paisa: int, skipped: int}
     */
    public function send(int $days = 7, bool $dryRun = false, ?CarbonInterface $asOf = null): array
    {
        $asOf ??= now();
        $cutoff = $asOf->copy()->addDays(max(0, $days))->toDateString();

        $due = Installment::query()
            ->select('installments.*')
            ->join('invoices', 'invoices.id', '=', 'installments.invoice_id')
            ->where('invoices.status', InvoiceStatus::Issued->value)
            ->whereColumn('installments.paid_paisa', '<', 'installments.amount_paisa')
            ->where('installments.status', '!=', InstallmentStatus::Paid->value)
            ->whereNull('installments.reminded_at')
            ->whereDate('installments.due_date', '<=', $cutoff)
            ->with(['invoice.enrollment.student'])
            ->orderBy('installments.due_date')
            ->orderBy('installments.id')
            ->get();

        $byStudent = $due->groupBy(
            fn (Installment $installment): string => (string) $installment->invoice?->enrollment?->student?->getKey(),
        );

        $result = ['students' => 0, 'installments' => 0, 'amount_paisa' => 0, 'skipped' => 0];

        foreach ($byStudent as $studentId => $installments) {
            $student = $installments->first()?->invoice?->enrollment?->student;

            if (! $student instanceof Student || trim((string) $student->email) === '') {
                // Nothing to deliver to yet. The rows stay unmarked, so fixing the
                // email later still gets the student their reminder.
                $result['skipped'] += $installments->count();

                continue;
            }

            $totalPaisa = $installments->sum(fn (Installment $installment): int => $installment->amount_paisa - $installment->paid_paisa);

            $result['students']++;
            $result['installments'] += $installments->count();
            $result['amount_paisa'] += $totalPaisa;

            if ($dryRun) {
                continue;
            }

            $this->deliver($student, $installments, $totalPaisa);
        }

        return $result;
    }

    /** @param Collection<int, Installment> $installments */
    private function deliver(Student $student, Collection $installments, int $totalPaisa): void
    {
        /** @var Installment $earliest */
        $earliest = $installments->first();

        try {
            Notification::send($student, new FeeReminderNotification(
                $student,
                // Display figure only: the authoritative amount stays in paisa.
                round($totalPaisa / 100, 2),
                $earliest->due_date->format('j M Y'),
            ));
        } catch (Throwable $exception) {
            NotificationDelivery::query()->create([
                'kind' => 'fee_reminder',
                'recipient' => (string) $student->email,
                'status' => 'failed',
                'sent_at' => null,
            ]);

            Log::error('finance.fee_reminder_failed', [
                'student_id' => $student->getKey(),
                'message' => $exception->getMessage(),
            ]);

            return;
        }

        // Marked after the send, so a transport failure leaves the reminder
        // eligible for the next run instead of silently swallowing it.
        Installment::query()
            ->whereKey($installments->pluck('id')->all())
            ->update(['reminded_at' => now()]);

        NotificationDelivery::query()->create([
            'kind' => 'fee_reminder',
            'recipient' => (string) $student->email,
            'status' => 'sent',
            'sent_at' => now(),
        ]);
    }
}
