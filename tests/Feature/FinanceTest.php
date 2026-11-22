<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Finance\Actions\ApproveDiscountAction;
use App\Modules\Finance\Actions\RecordPaymentAction;
use App\Modules\Finance\Actions\RejectDiscountAction;
use App\Modules\Finance\Enums\DiscountStatus;
use App\Modules\Finance\Enums\DiscountType;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Enums\LedgerAccount;
use App\Modules\Finance\Enums\PaymentMethod;
use App\Modules\Finance\Filament\Resources\Discounts\Pages\ListDiscounts;
use App\Modules\Finance\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Modules\Finance\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Modules\Finance\Models\Discount;
use App\Modules\Finance\Models\FeeAssignment;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\InvoiceLine;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Services\FinanceService;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

final class FinanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(BranchContext::class)->clear();
    }

    public function test_fee_assignment_snapshots_the_enrollment_fee_and_structure(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment, $feeStructure] = $this->enrollmentWithFee(totalPaisa: 5_000_000);

        $assignment = app(FinanceService::class)->assignFeeFor($enrollment);

        $this->assertSame($enrollment->id, $assignment->enrollment_id);
        $this->assertSame($feeStructure->id, $assignment->fee_structure_id);
        $this->assertSame(5_000_000, $assignment->base_paisa);
        $this->assertSame(0, $assignment->discount_paisa);
        $this->assertSame(5_000_000, $assignment->payable_paisa);
    }

    public function test_fee_assignment_is_idempotent_per_enrollment(): void
    {
        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 3_000_000);

        $first = app(FinanceService::class)->assignFeeFor($enrollment);
        $second = app(FinanceService::class)->assignFeeFor($enrollment);

        $this->assertSame($first->id, $second->id);
    }

    public function test_invoice_is_generated_idempotently_per_enrollment_and_plan(): void
    {
        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 4_000_000);

        app(FinanceService::class)->assignFeeFor($enrollment);

        $first = app(FinanceService::class)->generateInvoice($enrollment);
        $second = app(FinanceService::class)->generateInvoice($enrollment);

        $this->assertSame($first->id, $second->id);
        $this->assertSame($first->number, $second->number);
        $this->assertSame(InvoiceStatus::Issued, $first->status);
    }

    public function test_invoice_amount_equals_the_sum_of_its_lines(): void
    {
        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 5_000_000);

        $assignment = app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $this->assertSame(
            $assignment->payable_paisa,
            $invoice->amount_paisa,
            'The invoice total must match the payable amount on the fee assignment.',
        );

        $lineTotal = $invoice->lines->sum(fn (InvoiceLine $line): int => $line->total_paisa);

        $this->assertSame($invoice->amount_paisa, $lineTotal, 'The invoice total must equal the sum of its lines.');
    }

    public function test_an_unpriced_enrollment_generates_a_zero_invoice(): void
    {
        $branch = $this->branch();
        $course = Course::factory()->create(['branch_id' => $branch->id, 'fee_total_paisa' => 0]);
        $feeStructure = FeeStructure::factory()->create([
            'course_id' => $course->id,
            'version' => 1,
            'total_paisa' => 0,
            'effective_from' => now()->toDateString(),
        ]);
        $batchCode = 'FIN-'.str_pad((string) ($course->id), 3, '0', STR_PAD_LEFT);
        $batch = $this->batch($branch, $course, $batchCode);
        $student = $this->activeStudent($branch);

        $enrollment = app(EnrollmentService::class)->enroll(
            $student,
            $batch,
        );

        $assignment = app(FinanceService::class)->assignFeeFor($enrollment);

        $this->assertSame(0, $assignment->base_paisa);
        $this->assertSame(0, $assignment->payable_paisa);

        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $this->assertSame(0, $invoice->amount_paisa);
        $this->assertSame(0, $invoice->lines->sum(fn (InvoiceLine $line): int => $line->total_paisa));
    }

    public function test_a_discount_request_can_be_approved_and_applied_to_the_assignment(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment, $feeStructure] = $this->enrollmentWithFee(totalPaisa: 5_000_000);
        $assignment = app(FinanceService::class)->assignFeeFor($enrollment);

        $approver = User::factory()->create();
        $approver->assignRole('accountant');

        $discount = Discount::factory()->create([
            'enrollment_id' => $enrollment->id,
            'type' => DiscountType::Fixed,
            'value_paisa' => 500_000,
            'status' => DiscountStatus::Pending,
        ]);

        app(ApproveDiscountAction::class)->handle($discount, $approver);

        $assignment->refresh();

        $this->assertSame(DiscountStatus::Approved, $discount->fresh()->status);
        $this->assertSame(500_000, $assignment->discount_paisa);
        $this->assertSame(4_500_000, $assignment->payable_paisa);
    }

    public function test_a_percentage_discount_is_resolved_against_the_base_and_stored(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 3_000_000);
        $assignment = app(FinanceService::class)->assignFeeFor($enrollment);

        $approver = User::factory()->create();
        $approver->assignRole('accountant');

        $discount = Discount::factory()->create([
            'enrollment_id' => $enrollment->id,
            'type' => DiscountType::Percent,
            'value_paisa' => 1000, // 10.00%
            'status' => DiscountStatus::Pending,
        ]);

        app(ApproveDiscountAction::class)->handle($discount, $approver);

        $assignment->refresh();

        $this->assertSame(DiscountStatus::Approved, $discount->fresh()->status);
        $this->assertSame(300_000, $assignment->discount_paisa);
        $this->assertSame(2_700_000, $assignment->payable_paisa);
    }

    public function test_a_percentage_discount_rounds_half_up_to_the_paisa(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 1_000_001); // 10,000.01 rupees
        $assignment = app(FinanceService::class)->assignFeeFor($enrollment);

        $approver = User::factory()->create();
        $approver->assignRole('accountant');

        $discount = Discount::factory()->create([
            'enrollment_id' => $enrollment->id,
            'type' => DiscountType::Percent,
            'value_paisa' => 750, // 7.50%
            'status' => DiscountStatus::Pending,
        ]);

        app(ApproveDiscountAction::class)->handle($discount, $approver);

        $assignment->refresh();

        $this->assertSame(75_000, $assignment->discount_paisa);
        $this->assertSame(925_001, $assignment->payable_paisa);
    }

    public function test_only_an_accountant_can_approve_a_discount(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 1_000_000);
        $assignment = app(FinanceService::class)->assignFeeFor($enrollment);

        $discount = Discount::factory()->create([
            'enrollment_id' => $enrollment->id,
            'type' => DiscountType::Fixed,
            'value_paisa' => 100_000,
            'status' => DiscountStatus::Pending,
        ]);

        $instructor = User::factory()->create();
        $instructor->assignRole('instructor');

        $this->assertFalse(Gate::forUser($instructor)->allows('approve', $discount));
    }

    public function test_a_discount_request_can_be_rejected(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 1_000_000);
        $assignment = app(FinanceService::class)->assignFeeFor($enrollment);

        $actor = User::factory()->create();
        $actor->assignRole('accountant');

        $discount = Discount::factory()->create([
            'enrollment_id' => $enrollment->id,
            'type' => DiscountType::Fixed,
            'value_paisa' => 100_000,
            'status' => DiscountStatus::Pending,
        ]);

        app(RejectDiscountAction::class)->handle($discount, $actor, 'Not approved for this intake.');

        $this->assertSame(DiscountStatus::Rejected, $discount->fresh()->status);
        $this->assertSame('Not approved for this intake.', $discount->fresh()->rejection_note);
        $this->assertSame(0, $assignment->refresh()->discount_paisa);
    }

    public function test_invoice_numbering_is_sequential_per_branch(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $branch = $this->branch();

        [$enrollmentA] = $this->enrollmentWithFee($branch, totalPaisa: 1_000_000);
        [$enrollmentB] = $this->enrollmentWithFee($branch, totalPaisa: 2_000_000);

        app(FinanceService::class)->assignFeeFor($enrollmentA);
        app(FinanceService::class)->assignFeeFor($enrollmentB);

        $invoiceA = app(FinanceService::class)->generateInvoice($enrollmentA);
        $invoiceB = app(FinanceService::class)->generateInvoice($enrollmentB);

        $this->assertMatchesRegularExpression('/^INV-'.preg_quote($branch->code).'-\d{5}$/', $invoiceA->number);
        $this->assertMatchesRegularExpression('/^INV-'.preg_quote($branch->code).'-\d{5}$/', $invoiceB->number);
        $this->assertGreaterThan($invoiceA->number, $invoiceB->number);
    }

    public function test_an_approved_discount_reflows_into_the_issued_invoice_balance(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 5_000_000);

        $assignment = app(FinanceService::class)->assignFeeFor($enrollment);

        // Approve the discount before issuing the invoice so the invoice reflects it.
        $approver = User::factory()->create();
        $approver->assignRole('accountant');

        $discount = Discount::factory()->create([
            'enrollment_id' => $enrollment->id,
            'type' => DiscountType::Fixed,
            'value_paisa' => 1_000_000,
            'status' => DiscountStatus::Pending,
        ]);

        app(ApproveDiscountAction::class)->handle($discount, $approver);

        $assignment->refresh();
        $this->assertSame(4_000_000, $assignment->payable_paisa);

        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $this->assertSame(4_000_000, $invoice->amount_paisa);
    }

    public function test_regenerating_an_invoice_does_not_reprice_an_issued_invoice(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 5_000_000);
        $assignment = app(FinanceService::class)->assignFeeFor($enrollment);

        $invoice = app(FinanceService::class)->generateInvoice($enrollment);
        $originalNumber = $invoice->number;

        // A discount approved after issuance changes the assignment, not the invoice.
        $approver = User::factory()->create();
        $approver->assignRole('accountant');

        $discount = Discount::factory()->create([
            'enrollment_id' => $enrollment->id,
            'type' => DiscountType::Fixed,
            'value_paisa' => 1_000_000,
            'status' => DiscountStatus::Pending,
        ]);

        app(ApproveDiscountAction::class)->handle($discount, $approver);

        $this->assertSame(4_000_000, $assignment->refresh()->payable_paisa);

        $regenerated = app(FinanceService::class)->generateInvoice($enrollment);

        $this->assertSame($invoice->id, $regenerated->id);
        $this->assertSame(5_000_000, $regenerated->amount_paisa, 'An issued invoice must not be re-priced.');
        $this->assertSame($originalNumber, $regenerated->number);
        $this->assertSame(
            $regenerated->amount_paisa,
            $regenerated->lines->sum(fn (InvoiceLine $line): int => $line->total_paisa),
        );
    }

    public function test_completing_a_draft_invoice_prices_it_and_rebuilds_its_lines(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 5_000_000);
        $assignment = app(FinanceService::class)->assignFeeFor($enrollment);

        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        // Put the invoice back into draft to model a draft that awaited pricing.
        $invoice->forceFill(['status' => InvoiceStatus::Draft])->save();

        $approver = User::factory()->create();
        $approver->assignRole('accountant');

        $discount = Discount::factory()->create([
            'enrollment_id' => $enrollment->id,
            'type' => DiscountType::Fixed,
            'value_paisa' => 500_000,
            'status' => DiscountStatus::Pending,
        ]);

        app(ApproveDiscountAction::class)->handle($discount, $approver);

        $this->assertSame(4_500_000, $assignment->refresh()->payable_paisa);

        $issued = app(FinanceService::class)->generateInvoice($enrollment);

        $this->assertSame(InvoiceStatus::Issued, $issued->status);
        $this->assertSame(4_500_000, $issued->amount_paisa);
        $this->assertSame(
            $issued->amount_paisa,
            $issued->lines->sum(fn (InvoiceLine $line): int => $line->total_paisa),
        );
    }

    public function test_the_discount_table_shows_a_percentage_as_a_percentage(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 1_000_000);

        $accountant = User::factory()->create();
        $accountant->assignRole('accountant');

        $percent = Discount::factory()->create([
            'enrollment_id' => $enrollment->id,
            'type' => DiscountType::Percent,
            'value_paisa' => 750, // 7.50%
            'status' => DiscountStatus::Pending,
        ]);

        $fixed = Discount::factory()->create([
            'enrollment_id' => $enrollment->id,
            'type' => DiscountType::Fixed,
            'value_paisa' => 250_000,
            'status' => DiscountStatus::Pending,
        ]);

        $this->actingAs($accountant);

        Livewire::test(ListDiscounts::class)
            ->assertTableColumnFormattedStateSet('value_paisa', '7.5%', $percent)
            ->assertTableColumnFormattedStateSet('value_paisa', 'Rs 2,500.00', $fixed);
    }

    public function test_the_invoice_edit_form_cannot_overwrite_the_derived_total(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 5_000_000);

        app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $accountant = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $accountant->assignRole('accountant');

        $this->actingAs($accountant);
        app(BranchContext::class)->set($invoice->branch_id);

        // A crafted payload can still submit the read-only field; the form must
        // drop it instead of overwriting the derived total with a rupee figure.
        Livewire::test(EditInvoice::class, ['record' => $invoice->getRouteKey()])
            ->fillForm([
                'issued_at' => $invoice->issued_at?->toDateString(),
                'due_date' => $invoice->due_date?->toDateString(),
                'amount_paisa' => '1.00',
                'status' => InvoiceStatus::Issued->value,
            ])
            ->call('save');

        $this->assertSame(
            5_000_000,
            $invoice->fresh()->amount_paisa,
            'The invoice total is derived from the fee assignment and must never be written from the form.',
        );
    }

    public function test_voiding_an_invoice_requires_the_manage_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 1_000_000);

        app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $accountant = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $accountant->assignRole('accountant');

        // Institute owners can view invoices but not manage them.
        $owner = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $owner->assignRole('institute_owner');

        $this->assertTrue(Gate::forUser($accountant)->allows('void', $invoice));
        $this->assertFalse(Gate::forUser($owner)->allows('void', $invoice));
    }

    public function test_a_paid_invoice_cannot_be_voided_from_the_invoice_table(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 1_000_000);

        app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);
        $invoice->forceFill(['status' => InvoiceStatus::Paid])->save();

        $accountant = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $accountant->assignRole('accountant');

        $this->actingAs($accountant);
        app(BranchContext::class)->set($invoice->branch_id);

        // The action is hidden for a paid invoice, but a crafted payload can still
        // reach its handler, which must refuse the write on its own.
        $page = Livewire::test(ListInvoices::class)
            ->assertActionHidden(TestAction::make('void')->table($invoice));

        $action = $page->instance()->getTable()->getAction('void');

        $this->assertNotNull($action, 'The void action must exist on the invoice table.');

        $action->record($invoice)->call();

        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
    }

    public function test_finance_writes_are_audited(): void
    {
        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 1_000_000);

        app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $this->assertTrue(AuditLog::query()
            ->where('entity_type', FeeAssignment::class)
            ->where('action', FeeAssignment::class.'.created')
            ->exists(), 'Creating a fee assignment must be audited.');

        $this->assertTrue(AuditLog::query()
            ->where('entity_type', Invoice::class)
            ->where('entity_id', (string) $invoice->id)
            ->where('action', Invoice::class.'.created')
            ->exists(), 'Creating an invoice must be audited.');
    }

    public function test_inforcefor_finds_a_fee_structure_with_todays_effective_date(): void
    {
        $branch = $this->branch();
        $course = Course::factory()->create(['branch_id' => $branch->id, 'fee_total_paisa' => 5_000_000]);
        $today = now()->toDateString();
        $feeStructure = FeeStructure::create([
            'course_id' => $course->id,
            'version' => 1,
            'total_paisa' => 5_000_000,
            'effective_from' => $today,
        ]);

        $batchCode = 'FIN-'.str_pad((string) ($course->id), 3, '0', STR_PAD_LEFT);
        $batch = $this->batch($branch, $course, $batchCode);
        $student = $this->activeStudent($branch);

        app(EnrollmentService::class)->enroll(
            $student,
            $batch,
        );

        $found = FeeStructure::inForceFor($course->id, now());

        $this->assertNotNull($found, 'inForceFor should find a fee structure whose effective_from is today.');
        $this->assertSame($feeStructure->id, $found->id);
        $this->assertSame($today, $found->effective_from->toDateString());
    }

    public function test_recording_a_payment_reduces_the_outstanding_balance_and_posts_to_the_ledger(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 5_000_000);
        app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $accountant = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $accountant->assignRole('accountant');

        $payment = app(RecordPaymentAction::class)->handle(
            $invoice,
            amountPaisa: 2_000_000,
            method: PaymentMethod::Cash,
            collector: $accountant,
            reference: 'CASH-1042',
        );

        $this->assertSame(2_000_000, $payment->amount_paisa);
        $this->assertSame(PaymentMethod::Cash, $payment->method);
        $this->assertSame($accountant->id, $payment->recorded_by);
        $this->assertSame('CASH-1042', $payment->reference);

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Issued, $invoice->status);
        $this->assertSame(3_000_000, $invoice->outstanding()->toPaisa(), 'A partial payment leaves the rest owed.');

        $entry = LedgerEntry::query()->sole();

        $this->assertSame(LedgerAccount::FeeRevenue, $entry->account);
        $this->assertSame(0, $entry->debit_paisa);
        $this->assertSame(2_000_000, $entry->credit_paisa);
        $this->assertSame($payment->getMorphClass(), $entry->reference_type);
        $this->assertSame($payment->id, (int) $entry->reference_id);
        $this->assertTrue($entry->reference?->is($payment), 'The ledger entry must point back at the payment.');

        $this->assertTrue(AuditLog::query()
            ->where('entity_type', Payment::class)
            ->where('action', Payment::class.'.created')
            ->exists(), 'Recording a payment must be audited.');
    }

    public function test_paying_the_outstanding_balance_settles_the_invoice(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 3_000_000);
        app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $accountant = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $accountant->assignRole('accountant');

        $action = app(RecordPaymentAction::class);

        $action->handle($invoice, 1_000_000, PaymentMethod::Bank, $accountant, reference: 'TRX-9');

        $this->assertSame(InvoiceStatus::Issued, $invoice->fresh()->status);

        $action->handle($invoice, 2_000_000, PaymentMethod::Cash, $accountant, reference: 'CASH-7');

        $invoice->refresh();

        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(0, $invoice->outstanding()->toPaisa());
        $this->assertSame(2, LedgerEntry::query()->count(), 'Every payment posts exactly one ledger entry.');
    }

    public function test_a_payment_cannot_exceed_the_outstanding_balance(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 1_000_000);
        app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $accountant = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $accountant->assignRole('accountant');

        try {
            app(RecordPaymentAction::class)->handle($invoice, 1_000_001, PaymentMethod::Cash, $accountant, reference: 'CASH-1');
            $this->fail('An overpayment must be refused, not silently turned into credit.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame('A payment cannot exceed the outstanding balance.', $exception->getMessage());
        }

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, LedgerEntry::query()->count());
        $this->assertSame(1_000_000, $invoice->fresh()->outstanding()->toPaisa());
    }

    public function test_a_payment_cannot_be_recorded_against_a_void_invoice(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 1_000_000);
        app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);
        $invoice->forceFill(['status' => InvoiceStatus::Void])->save();

        $accountant = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $accountant->assignRole('accountant');

        try {
            app(RecordPaymentAction::class)->handle($invoice, 100_000, PaymentMethod::Cash, $accountant, reference: 'CASH-2');
            $this->fail('A void invoice must not take money.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame('Only an issued invoice can take a payment.', $exception->getMessage());
        }

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_recording_a_payment_requires_the_payment_permission_in_the_same_branch(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 1_000_000);
        app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $accountant = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $accountant->assignRole('accountant');

        // Institute owners can view invoices but do not take money.
        $owner = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $owner->assignRole('institute_owner');

        $otherBranch = User::factory()->create(['branch_id' => Branch::factory()->create(['code' => 'OTB'])->id]);
        $otherBranch->assignRole('accountant');

        $this->assertTrue(Gate::forUser($accountant)->allows('recordPayment', $invoice));
        $this->assertFalse(Gate::forUser($owner)->allows('recordPayment', $invoice));
        $this->assertFalse(Gate::forUser($otherBranch)->allows('recordPayment', $invoice));
    }

    public function test_the_invoice_table_shows_the_paid_and_outstanding_amounts(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 5_000_000);
        app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $accountant = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $accountant->assignRole('accountant');

        app(RecordPaymentAction::class)->handle($invoice, 2_000_000, PaymentMethod::Cash, $accountant, reference: 'CASH-1042');

        $this->actingAs($accountant);
        app(BranchContext::class)->set($invoice->branch_id);

        Livewire::test(ListInvoices::class)
            ->assertTableColumnFormattedStateSet('paid_paisa', 'Rs 20,000.00', $invoice)
            ->assertTableColumnFormattedStateSet('outstanding', 'Rs 30,000.00', $invoice);
    }

    public function test_a_payment_must_carry_a_reference(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 1_000_000);
        app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $accountant = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $accountant->assignRole('accountant');

        foreach (['', '   ', null] as $blank) {
            try {
                app(RecordPaymentAction::class)->handle($invoice, 100_000, PaymentMethod::Cash, $accountant, reference: $blank);
                $this->fail('A payment without a reference must be refused.');
            } catch (\InvalidArgumentException $exception) {
                $this->assertSame('A payment must have a reference.', $exception->getMessage());
            }
        }

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, LedgerEntry::query()->count());
        $this->assertSame(1_000_000, $invoice->fresh()->outstanding()->toPaisa());
    }

    public function test_a_payment_reference_is_capped_at_the_column_length(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 1_000_000);
        app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $accountant = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $accountant->assignRole('accountant');

        $action = app(RecordPaymentAction::class);

        try {
            $action->handle($invoice, 100_000, PaymentMethod::Cash, $accountant, reference: str_repeat('R', 121));
            $this->fail('A reference longer than the column must be refused.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame('A payment reference cannot be longer than 120 characters.', $exception->getMessage());
        }

        $this->assertSame(0, Payment::query()->count());

        // The boundary itself must still fit, or the limit would be off by one.
        $payment = $action->handle($invoice, 100_000, PaymentMethod::Cash, $accountant, reference: str_repeat('R', 120));

        $this->assertSame(str_repeat('R', 120), $payment->reference);
    }

    public function test_the_same_gateway_transaction_never_credits_twice(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 1_000_000);
        app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $finance = app(FinanceService::class);

        $first = $finance->recordPayment(
            $invoice,
            amountPaisa: 1_000_000,
            method: PaymentMethod::Gateway,
            reference: 'TXN-9',
            gatewayTxnId: 'TXN-9',
        );

        // The invoice is settled now; a retried callback must still return the
        // payment it already made rather than failing or posting again.
        $second = $finance->recordPayment(
            $invoice,
            amountPaisa: 1_000_000,
            method: PaymentMethod::Gateway,
            reference: 'TXN-9',
            gatewayTxnId: 'TXN-9',
        );

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(1, LedgerEntry::query()->count());
        $this->assertSame('TXN-9', $first->gateway_txn_id);
    }

    public function test_ledger_entries_are_append_only(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 1_000_000);
        app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $accountant = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $accountant->assignRole('accountant');

        app(RecordPaymentAction::class)->handle($invoice, 400_000, PaymentMethod::Cash, $accountant, reference: 'CASH-3');

        $entry = LedgerEntry::query()->sole();

        try {
            $entry->forceFill(['credit_paisa' => 1])->save();
            $this->fail('A ledger entry must never be updated.');
        } catch (\LogicException $exception) {
            $this->assertSame('Ledger entries are append-only and cannot be updated.', $exception->getMessage());
        }

        try {
            $entry->delete();
            $this->fail('A ledger entry must never be deleted.');
        } catch (\LogicException $exception) {
            $this->assertSame('Ledger entries are append-only and cannot be deleted.', $exception->getMessage());
        }

        $this->assertSame(400_000, $entry->fresh()->credit_paisa);
    }

    public function test_an_invoice_that_has_taken_a_payment_cannot_be_voided(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        [$enrollment] = $this->enrollmentWithFee(totalPaisa: 1_000_000);
        app(FinanceService::class)->assignFeeFor($enrollment);
        $invoice = app(FinanceService::class)->generateInvoice($enrollment);

        $accountant = User::factory()->create(['branch_id' => $invoice->branch_id]);
        $accountant->assignRole('accountant');

        app(RecordPaymentAction::class)->handle($invoice, 300_000, PaymentMethod::Cash, $accountant, reference: 'CASH-4');

        $this->actingAs($accountant);
        app(BranchContext::class)->set($invoice->branch_id);

        // The action is hidden for a settled invoice, but a crafted payload can
        // still reach its handler, which must refuse to strand the payment.
        $action = Livewire::test(ListInvoices::class)
            ->instance()
            ->getTable()
            ->getAction('void');

        $this->assertNotNull($action, 'The void action must exist on the invoice table.');

        $action->record($invoice)->call();

        $this->assertSame(InvoiceStatus::Issued, $invoice->fresh()->status);
    }

    /** @return array{Enrollment, FeeStructure} */
    private function enrollmentWithFee(
        ?Branch $branch = null,
        int $totalPaisa = 5_000_000,
    ): array {
        $branch ??= $this->branch();
        $course = Course::factory()->create([
            'branch_id' => $branch->id,
            'fee_total_paisa' => $totalPaisa,
        ]);
        $feeStructure = FeeStructure::factory()->create([
            'course_id' => $course->id,
            'version' => 1,
            'total_paisa' => $totalPaisa,
            'effective_from' => now()->toDateString(),
        ]);
        $batchCode = 'FIN-'.str_pad((string) ($course->id), 3, '0', STR_PAD_LEFT);
        $batch = $this->batch($branch, $course, $batchCode);
        $student = $this->activeStudent($branch);

        $enrollment = app(EnrollmentService::class)->enroll(
            $student,
            $batch,
        );

        return [$enrollment, $feeStructure];
    }

    private function branch(): Branch
    {
        return Branch::factory()->create(['code' => 'FIN']);
    }

    private function batch(Branch $branch, Course $course, string $code): Batch
    {
        return Batch::factory()->create([
            'branch_id' => $branch->id,
            'course_id' => $course->id,
            'code' => $code,
            'capacity' => 20,
            'status' => 'planned',
        ]);
    }

    private function activeStudent(Branch $branch): Student
    {
        return Student::factory()->create([
            'branch_id' => $branch->id,
            'status' => 'active',
        ]);
    }
}
