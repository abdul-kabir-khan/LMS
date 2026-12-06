<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Academics\Notifications\FeeReminderNotification;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Finance\Enums\InstallmentStatus;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Enums\PaymentMethod;
use App\Modules\Finance\Models\FeeAssignment;
use App\Modules\Finance\Models\Installment;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Services\FinanceService;
use App\Modules\Finance\Support\InstallmentAging;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\NotificationDelivery;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Installment scheduling (FR-FIN-02): the schedule must partition the invoice
 * exactly, settle in order, and drive ageing and reminders from its own dates
 * rather than the invoice's single final due date.
 */
final class InstallmentSchedulingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(BranchContext::class)->clear();
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    public function test_a_single_payment_invoice_schedules_the_full_amount(): void
    {
        [$enrollment, $assignment] = $this->enrollmentWithFee(1_000_000);

        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $this->assertCount(1, $invoice->installments);
        $this->assertSame($assignment->payable_paisa, $invoice->installments->sole()->amount_paisa);
        $this->assertSame($invoice->due_date->toDateString(), $invoice->installments->sole()->due_date->toDateString());
        $this->assertSame(InstallmentStatus::Pending, $invoice->installments->sole()->status);
    }

    public function test_a_split_plan_sums_to_the_payable_amount_and_orders_its_dates(): void
    {
        [$enrollment, $assignment] = $this->enrollmentWithFee(1_000_000);

        $invoice = app(FinanceService::class)->generateInvoice($enrollment, installmentCount: 3);

        $this->assertSame($assignment->payable_paisa, $invoice->installments->sum(fn (Installment $i): int => $i->amount_paisa),
            'The schedule must partition the invoice exactly, to the paisa.');

        // The remainder (1 paisa here) lands on the last installment.
        $this->assertSame([333_333, 333_333, 333_334], $invoice->installments->pluck('amount_paisa')->all());
        $this->assertSame([1, 2, 3], $invoice->installments->pluck('sequence')->all());

        $dates = $invoice->installments->pluck('due_date')->map->toDateString()->all();
        $this->assertSame($dates, array_values(array_unique($dates)), 'Each installment has its own due date.');
        $this->assertSame('2026-07-15', $dates[0], 'The first installment is due one interval after issue.');
        $this->assertSame('2026-08-14', $dates[1]);
        $this->assertSame('2026-09-13', $dates[2]);

        foreach ($invoice->installments as $installment) {
            $this->assertGreaterThan(now()->toDateString(), $installment->due_date->toDateString(),
                'A date in the past at creation would be unbillable.');
        }

        $this->assertSame('2026-09-13', $invoice->due_date->toDateString(),
            'The invoice due date is the final installment, not the first.');
    }

    public function test_regeneration_does_not_duplicate_or_resplit_the_schedule(): void
    {
        [$enrollment] = $this->enrollmentWithFee(900_000);

        $finance = app(FinanceService::class);
        $first = $finance->generateInvoice($enrollment, installmentCount: 3);

        $second = $finance->generateInvoice($enrollment, installmentCount: 6);

        $this->assertSame($first->id, $second->id);
        $this->assertCount(3, $second->installments, 'An issued schedule is never re-split.');
        $this->assertSame(900_000, $second->installments->sum(fn (Installment $i): int => $i->amount_paisa));
    }

    public function test_payments_settle_installments_in_order(): void
    {
        [$enrollment] = $this->enrollmentWithFee(300_000);

        $finance = app(FinanceService::class);
        $invoice = $finance->generateInvoice($enrollment, installmentCount: 3);
        $collector = User::factory()->create(['branch_id' => $invoice->branch_id]);

        $finance->recordPayment($invoice, 150_000, PaymentMethod::Cash, $collector, reference: 'CASH-1');

        $installments = $invoice->fresh()->installments;

        $this->assertSame(InstallmentStatus::Paid, $installments[0]->status, 'The first installment is settled first.');
        $this->assertSame(50_000, $installments[1]->paid_paisa, 'A payment crossing a boundary splits across installments.');
        $this->assertSame(50_000, $installments[1]->outstanding()->toPaisa());
        $this->assertSame(InstallmentStatus::Partial, $installments[1]->status);
        $this->assertSame(InstallmentStatus::Pending, $installments[2]->status);
        $this->assertSame(150_000, $installments->sum(fn (Installment $i): int => $i->paid_paisa));

        $finance->recordPayment($invoice, 150_000, PaymentMethod::Bank, $collector, reference: 'TRX-2');

        $settled = $invoice->fresh();

        $this->assertSame(InvoiceStatus::Paid, $settled->status);
        $this->assertSame(0, $settled->outstanding()->toPaisa());
        $this->assertTrue($settled->installments->every(fn (Installment $i): bool => $i->isPaid()),
            'Paying the invoice settles every installment.');
    }

    public function test_aging_buckets_follow_installment_due_dates_and_ignore_paid_rows(): void
    {
        [$enrollment] = $this->enrollmentWithFee(300_000);

        $finance = app(FinanceService::class);
        $invoice = $finance->generateInvoice(
            $enrollment,
            dueDate: now()->subDays(45),
            installmentCount: 3,
        );

        $asOf = now();

        $report = InstallmentAging::forBranch($invoice->branch_id, $asOf);

        $this->assertSame(100_000, $report['buckets']['31-60']['amount_paisa'], 'The installment 45 days late is 31-60.');
        $this->assertSame(100_000, $report['buckets']['1-30']['amount_paisa'], 'The installment 15 days late is 1-30.');
        $this->assertSame(100_000, $report['buckets']['current']['amount_paisa'], 'The installment still to come is current.');
        $this->assertSame(0, $report['buckets']['90+']['amount_paisa']);
        $this->assertSame(300_000, $report['total']['amount_paisa']);
        $this->assertSame(3, $report['total']['count']);

        // Settle the oldest row: it must leave the report entirely.
        $collector = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $finance->recordPayment($invoice, 100_000, PaymentMethod::Cash, $collector, reference: 'CASH-9');

        $after = InstallmentAging::forBranch($invoice->branch_id, $asOf);

        $this->assertSame(0, $after['buckets']['31-60']['amount_paisa']);
        $this->assertSame(0, $after['buckets']['31-60']['count']);
        $this->assertSame(200_000, $after['total']['amount_paisa']);
    }

    public function test_each_installment_is_reminded_once_and_only_when_near_its_date(): void
    {
        Notification::fake();

        [$enrollment, , $student] = $this->enrollmentWithFee(300_000);

        $invoice = app(FinanceService::class)->generateInvoice(
            $enrollment,
            dueDate: now()->addDay(),
            installmentCount: 3,
        );

        $this->artisan('finance:remind', ['--days' => 7])->assertExitCode(0);

        Notification::assertSentTimes(FeeReminderNotification::class, 1);
        Notification::assertSentTo($student, FeeReminderNotification::class);

        $this->assertNotNull($invoice->installments[0]->fresh()->reminded_at);
        $this->assertNull($invoice->installments[1]->fresh()->reminded_at,
            'The second installment is 31 days away and stays unreminded.');
        $this->assertSame(1, NotificationDelivery::query()->where('kind', 'fee_reminder')->count());

        // A second run must not resend the same installment.
        $this->artisan('finance:remind', ['--days' => 7])->assertExitCode(0);

        Notification::assertSentTimes(FeeReminderNotification::class, 1);
        $this->assertSame(1, NotificationDelivery::query()->where('kind', 'fee_reminder')->count());
    }

    public function test_a_dry_run_reports_without_sending_or_marking(): void
    {
        Notification::fake();

        [$enrollment] = $this->enrollmentWithFee(100_000);

        $invoice = app(FinanceService::class)->generateInvoice($enrollment, dueDate: now()->addDay());

        $this->artisan('finance:remind', ['--days' => 7, '--dry-run' => true])->assertExitCode(0);

        Notification::assertNothingSent();
        $this->assertNull($invoice->installments->sole()->fresh()->reminded_at);
        $this->assertSame(0, NotificationDelivery::query()->count());
    }

    /** @return array{Enrollment, FeeAssignment, Student} */
    private function enrollmentWithFee(int $totalPaisa): array
    {
        $branch = Branch::factory()->create(['code' => 'INS']);
        $course = Course::factory()->create([
            'branch_id' => $branch->id,
            'fee_total_paisa' => $totalPaisa,
        ]);
        FeeStructure::factory()->create([
            'course_id' => $course->id,
            'version' => 1,
            'total_paisa' => $totalPaisa,
            'effective_from' => now()->toDateString(),
        ]);
        $batch = Batch::factory()->create([
            'branch_id' => $branch->id,
            'course_id' => $course->id,
            'code' => 'INS-'.str_pad((string) $course->id, 3, '0', STR_PAD_LEFT),
            'capacity' => 20,
            'status' => 'planned',
        ]);
        $student = Student::factory()->create([
            'branch_id' => $branch->id,
            'status' => 'active',
            'email' => 'student'.fake()->unique()->numerify('###').'@example.test',
        ]);

        $enrollment = app(EnrollmentService::class)->enroll($student, $batch);

        $assignment = app(FinanceService::class)->assignFeeFor($enrollment);

        return [$enrollment, $assignment, $student];
    }
}
