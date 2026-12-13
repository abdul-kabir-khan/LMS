<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Enums\LedgerAccount;
use App\Modules\Finance\Enums\PaymentMethod;
use App\Modules\Finance\Enums\RefundStatus;
use App\Modules\Finance\Filament\Pages\FinanceReport;
use App\Modules\Finance\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Modules\Finance\Filament\Resources\Refunds\Pages\ListRefunds;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Finance\Models\Refund;
use App\Modules\Finance\Services\FinanceService;
use App\Modules\Finance\Support\InstallmentAging;
use App\Modules\Finance\Support\LedgerReconciliation;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use App\Support\Money;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PDO;
use Tests\TestCase;

/**
 * Refunds with two-person approval (FR-FIN-08, DATA_MODEL.md §3.5).
 *
 * A request posts nothing; approval by a second person reverses the ledger and
 * issues the `CR-` credit receipt. The authorization rules are part of the
 * feature, not the UI: permission and requester ≠ approver are checked here.
 */
final class RefundTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(BranchContext::class)->clear();

        config(['institute.documents_disk' => 'local']);
        Storage::fake('local');

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_approval_reverses_the_ledger_and_issues_a_credit_receipt(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);
        $requester = $this->userWithRole('accountant', $branch);
        $approver = $this->userWithRole('accountant', $branch);

        $refund = app(FinanceService::class)->requestRefund($payment, 1_500_000, 'Student withdrew', $requester);

        $this->assertSame(RefundStatus::Requested, $refund->status);
        $this->assertNull($refund->approved_by);
        $this->assertNull($refund->processed_at);
        $this->assertSame(1, LedgerEntry::query()->count(), 'Requesting a refund posts nothing.');
        $this->assertSame(InvoiceStatus::Paid, $payment->invoice->fresh()->status);

        $approved = app(FinanceService::class)->approveRefund($refund, $approver);

        $this->assertSame(RefundStatus::Approved, $approved->status);
        $this->assertSame($approver->id, $approved->approved_by);
        $this->assertNotNull($approved->processed_at);

        $entries = LedgerEntry::query()
            ->where('reference_type', $refund->getMorphClass())
            ->where('reference_id', $refund->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $entries, 'A refund posts one reversal and one refund line.');

        $this->assertSame(LedgerAccount::FeeRevenue, $entries[0]->account);
        $this->assertSame(1_500_000, $entries[0]->debit_paisa);
        $this->assertSame(0, $entries[0]->credit_paisa);

        $this->assertSame(LedgerAccount::Refund, $entries[1]->account);
        $this->assertSame(0, $entries[1]->debit_paisa);
        $this->assertSame(1_500_000, $entries[1]->credit_paisa);

        $invoice = $payment->invoice->fresh();

        $this->assertSame(InvoiceStatus::Issued, $invoice->status, 'A refunded invoice is owed again.');
        $this->assertSame(1_500_000, $invoice->outstanding()->toPaisa());
        $this->assertSame(3_500_000, $invoice->paid()->toPaisa(), 'Outstanding is net of the refund.');

        $receipt = $approved->receipt;

        $this->assertInstanceOf(Receipt::class, $receipt);
        $this->assertTrue($receipt->isCredit());
        $this->assertSame($refund->id, $receipt->refund_id);
        $this->assertSame('CR-RCP-'.now()->year.'-00001', $receipt->number);
        $this->assertNotNull($receipt->pdfFile);

        $pdf = Storage::disk($receipt->pdfFile->disk)->get($receipt->pdfFile->key);

        $this->assertIsString($pdf);
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_a_refund_cannot_exceed_the_net_paid_amount(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);
        $accountant = $this->userWithRole('accountant', $branch);

        $this->expectException(\InvalidArgumentException::class);

        app(FinanceService::class)->requestRefund($payment, 5_000_001, 'Too much', $accountant);
    }

    public function test_a_second_approved_refund_cannot_exceed_the_net_paid_amount(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);
        $requester = $this->userWithRole('accountant', $branch);
        $approver = $this->userWithRole('accountant', $branch);

        $finance = app(FinanceService::class);

        $first = $finance->requestRefund($payment, 3_000_000, 'Partial withdrawal', $requester);
        $finance->approveRefund($first, $approver);

        $this->expectException(\InvalidArgumentException::class);

        $finance->requestRefund($payment, 2_500_000, 'More than remains', $requester);
    }

    public function test_a_second_pending_refund_for_the_same_payment_is_refused(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);
        $accountant = $this->userWithRole('accountant', $branch);

        $finance = app(FinanceService::class);
        $finance->requestRefund($payment, 1_000_000, 'First request', $accountant);

        $this->expectException(\InvalidArgumentException::class);

        $finance->requestRefund($payment, 1_000_000, 'Second request', $accountant);
    }

    public function test_the_requester_cannot_approve_their_own_refund(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);
        $accountant = $this->userWithRole('accountant', $branch);

        $finance = app(FinanceService::class);
        $refund = $finance->requestRefund($payment, 1_000_000, 'Self approval attempt', $accountant);

        try {
            $finance->approveRefund($refund, $accountant);
            $this->fail('The requester must not be able to approve their own refund.');
        } catch (AuthorizationException) {
            // Expected: separation of duties.
        }

        $this->assertSame(RefundStatus::Requested, $refund->fresh()->status);
        $this->assertSame(1, LedgerEntry::query()->count(), 'A refused approval posts nothing.');
    }

    public function test_approval_requires_the_approve_permission(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);
        $accountant = $this->userWithRole('accountant', $branch);

        // Branch admins may ask for a refund but never approve one.
        $branchAdmin = $this->userWithRole('branch_admin', $branch);

        $finance = app(FinanceService::class);
        $refund = $finance->requestRefund($payment, 1_000_000, 'Requested by accountant', $accountant);

        $this->expectException(AuthorizationException::class);

        $finance->approveRefund($refund, $branchAdmin);
    }

    public function test_requesting_a_refund_requires_the_request_permission(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);

        // Institute owners read finance but do not move money.
        $owner = $this->userWithRole('institute_owner', $branch);

        $this->expectException(AuthorizationException::class);

        app(FinanceService::class)->requestRefund($payment, 1_000_000, 'Owner attempt', $owner);
    }

    public function test_another_branch_cannot_approve_the_refund(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);
        $accountant = $this->userWithRole('accountant', $branch);

        $otherBranch = Branch::factory()->create(['code' => 'OTH']);
        $outsider = $this->userWithRole('accountant', $otherBranch);

        $finance = app(FinanceService::class);
        $refund = $finance->requestRefund($payment, 1_000_000, 'Branch check', $accountant);

        $this->expectException(AuthorizationException::class);

        $finance->approveRefund($refund, $outsider);
    }

    public function test_a_refund_cannot_be_approved_twice(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);
        $requester = $this->userWithRole('accountant', $branch);
        $approver = $this->userWithRole('accountant', $branch);

        $finance = app(FinanceService::class);
        $refund = $finance->requestRefund($payment, 1_000_000, 'Once only', $requester);
        $finance->approveRefund($refund, $approver);

        try {
            $finance->approveRefund($refund->fresh(), $approver);
            $this->fail('An approved refund must not be approved again.');
        } catch (\InvalidArgumentException) {
            // Expected.
        }

        $this->assertSame(2, LedgerEntry::query()->where('reference_type', $refund->getMorphClass())->count());
        $this->assertSame(1, Receipt::query()->where('refund_id', $refund->id)->count(), 'One credit receipt per refund.');
    }

    public function test_rejecting_a_refund_posts_nothing_and_unblocks_a_new_request(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);
        $requester = $this->userWithRole('accountant', $branch);
        $approver = $this->userWithRole('accountant', $branch);

        $finance = app(FinanceService::class);
        $refund = $finance->requestRefund($payment, 1_000_000, 'Wrong student', $requester);

        $rejected = $finance->rejectRefund($refund, $approver);

        $this->assertSame(RefundStatus::Rejected, $rejected->status);
        $this->assertSame($approver->id, $rejected->approved_by);
        $this->assertSame(1, LedgerEntry::query()->count(), 'A rejection posts nothing.');
        $this->assertSame(0, Receipt::query()->where('refund_id', $refund->id)->count());
        $this->assertSame(InvoiceStatus::Paid, $payment->invoice->fresh()->status);

        // The payment is free again: a corrected request may take its place.
        $second = $finance->requestRefund($payment, 1_000_000, 'Correct student', $requester);

        $this->assertSame(RefundStatus::Requested, $second->status);
        $this->assertNotSame($refund->id, $second->id);
    }

    public function test_the_invoice_paid_total_nets_approved_refunds_when_loaded_as_an_aggregate(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);
        $requester = $this->userWithRole('accountant', $branch);
        $approver = $this->userWithRole('accountant', $branch);

        $finance = app(FinanceService::class);
        $finance->approveRefund(
            $finance->requestRefund($payment, 1_500_000, 'Partial refund', $requester),
            $approver,
        );

        $listed = Invoice::query()
            ->withSum('payments', 'amount_paisa')
            ->withSum([
                'refunds as refunds_sum_amount_paisa' => fn ($refunds) => $refunds
                    ->where('refunds.status', RefundStatus::Approved->value),
            ], 'refunds.amount_paisa')
            ->findOrFail($payment->invoice_id);

        $this->assertSame(1_500_000, (int) $listed->getAttribute('refunds_sum_amount_paisa'));
        $this->assertSame(3_500_000, $listed->paidPaisa(), 'The aggregate fast path must subtract approved refunds.');

        // Postgres returns SUM() as a numeric string, sqlite as a number: the model
        // must read either without a type error.
        $asStrings = $listed->forceFill([
            'payments_sum_amount_paisa' => '5000000',
            'refunds_sum_amount_paisa' => '1500000',
        ]);

        $this->assertSame(3_500_000, $asStrings->paidPaisa());
        $this->assertSame(3_500_000, $listed->paid()->toPaisa());
        $this->assertSame(1_500_000, $listed->outstanding()->toPaisa());
    }

    public function test_the_refund_totals_survive_a_driver_that_returns_aggregates_as_strings(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);
        $requester = $this->userWithRole('accountant', $branch);
        $approver = $this->userWithRole('accountant', $branch);

        $finance = app(FinanceService::class);
        $finance->approveRefund(
            $finance->requestRefund($payment, 1_500_000, 'Stringified aggregates', $requester),
            $approver,
        );

        // Postgres hands SUM() back as a numeric string; sqlite returns a number, so
        // the suite cannot see the type error. Stringifying the fetches reproduces
        // the driver's behaviour on sqlite.
        $pdo = DB::connection()->getPdo();
        $stringify = (bool) $pdo->getAttribute(PDO::ATTR_STRINGIFY_FETCHES);
        $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);

        try {
            $this->assertIsString(
                Refund::query()->sum('amount_paisa'),
                'The driver must return aggregates as strings for this test to prove anything.',
            );

            $invoice = $payment->invoice->fresh();

            $this->assertSame(3_500_000, $invoice->paidPaisa());
            $this->assertSame(1_500_000, $invoice->outstanding()->toPaisa());
            $this->assertSame(3_500_000, $invoice->paid()->toPaisa());

            // Reading approved refunds is also how the next request is capped.
            $second = $finance->requestRefund($payment, 1_000_000, 'Second partial refund', $requester);

            $this->assertSame(RefundStatus::Requested, $second->status);
        } finally {
            $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, $stringify);
        }
    }

    public function test_staff_request_a_refund_on_the_invoice_and_approve_it_on_the_refunds_page(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);
        $requester = $this->userWithRole('accountant', $branch);
        $approver = $this->userWithRole('accountant', $branch);

        $this->actingAs($requester);
        app(BranchContext::class)->set($branch->id);

        $request = Livewire::test(ListInvoices::class)
            ->instance()
            ->getTable()
            ->getAction('requestRefund');

        $this->assertNotNull($request, 'The invoice table must offer a refund request.');

        $request->record($payment->invoice)
            ->data([
                'payment_id' => (string) $payment->id,
                'amount_rupees' => '15000',
                'reason' => 'Student withdrew',
            ])
            ->call();

        $refund = Refund::query()->sole();

        $this->assertSame(1_500_000, $refund->amount_paisa);
        $this->assertSame($requester->id, $refund->requested_by);
        $this->assertSame(RefundStatus::Requested, $refund->status);

        $this->actingAs($approver);
        app(BranchContext::class)->set($branch->id);

        $approve = Livewire::test(ListRefunds::class)
            ->instance()
            ->getTable()
            ->getAction('approve');

        $this->assertNotNull($approve, 'The refunds page must offer approval.');

        $approve->record($refund)->call();

        $approved = $refund->fresh();

        $this->assertSame(RefundStatus::Approved, $approved->status);
        $this->assertNotNull($approved->receipt);
    }

    public function test_the_finance_report_totals_equal_the_ledger_sums_for_the_same_filter(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);
        $second = $this->payment($branch, 2_000_000);

        $requester = $this->userWithRole('accountant', $branch);
        $approver = $this->userWithRole('accountant', $branch);
        $finance = app(FinanceService::class);

        $finance->approveRefund(
            $finance->requestRefund($payment, 1_500_000, 'Report check', $requester),
            $approver,
        );

        // A refund still awaiting approval must not move any reported total.
        $finance->requestRefund($second, 500_000, 'Still pending', $requester);

        $from = now()->subDays(7);
        $to = now();

        $report = $finance->ledgerReport($from, $to);

        $ledger = fn (LedgerAccount $account) => LedgerEntry::query()
            ->whereDate('entry_date', '>=', $from->toDateString())
            ->whereDate('entry_date', '<=', $to->toDateString())
            ->where('account', $account->value);

        foreach (LedgerAccount::cases() as $account) {
            $this->assertSame(
                (int) $ledger($account)->sum('debit_paisa'),
                $report['accounts'][$account->value]['debit'],
                "Debits for {$account->value} must equal the ledger rows for the same filter.",
            );

            $this->assertSame(
                (int) $ledger($account)->sum('credit_paisa'),
                $report['accounts'][$account->value]['credit'],
                "Credits for {$account->value} must equal the ledger rows for the same filter.",
            );
        }

        $this->assertSame(7_000_000, $report['collections']);
        $this->assertSame(1_500_000, $report['refunds'], 'Only the approved refund reverses revenue.');
        $this->assertSame(5_500_000, $report['net_revenue']);

        $this->assertSame($report['collections'], (int) $ledger(LedgerAccount::FeeRevenue)->sum('credit_paisa'));
        $this->assertSame($report['refunds'], (int) $ledger(LedgerAccount::FeeRevenue)->sum('debit_paisa'));

        $empty = $finance->ledgerReport(now()->subDays(30), now()->subDays(20));

        $this->assertSame(0, $empty['collections']);
        $this->assertSame(0, $empty['refunds']);
        $this->assertSame(0, $empty['net_revenue']);
    }

    public function test_the_aging_report_counts_a_refunded_invoice_as_owed_again(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);

        $requester = $this->userWithRole('accountant', $branch);
        $approver = $this->userWithRole('accountant', $branch);
        $finance = app(FinanceService::class);

        $invoice = $payment->invoice;
        $enrollment = $invoice->enrollment;

        $this->assertSame(0, array_sum($finance->agingReport($enrollment)), 'A settled invoice is not aged.');

        $finance->approveRefund(
            $finance->requestRefund($payment, 1_500_000, 'Aged again', $requester),
            $approver,
        );

        $this->assertSame(
            1_500_000,
            array_sum($finance->agingReport($enrollment->fresh())),
            'The ageing report counts what the refund reopened, not the full invoice.',
        );
    }

    public function test_the_finance_report_page_shows_the_ledger_totals(): void
    {
        $branch = $this->branch();
        $payment = $this->payment($branch);

        $requester = $this->userWithRole('accountant', $branch);
        $approver = $this->userWithRole('accountant', $branch);
        $finance = app(FinanceService::class);

        $finance->approveRefund(
            $finance->requestRefund($payment, 1_500_000, 'Page check', $requester),
            $approver,
        );

        $this->actingAs($this->userWithRole('accountant', $branch));
        app(BranchContext::class)->set($branch->id);

        Livewire::test(FinanceReport::class)
            ->assertSee(Money::fromPaisa(5_000_000)->format())
            ->assertSee(Money::fromPaisa(1_500_000)->format())
            ->assertSee(Money::fromPaisa(3_500_000)->format());
    }

    public function test_the_finance_report_route_renders_inside_the_panel_layout(): void
    {
        // A panel route, not the TOTP challenge, is what this test covers.
        config()->set('institute.require_mfa', false);

        $branch = $this->branch();
        $this->payment($branch);

        $this->actingAs($this->userWithRole('accountant', $branch));

        // Livewire::test() renders the component on its own, so it stayed green
        // while the real page discarded its content and served an empty <main>.
        $this->get('/admin/finance-report')
            ->assertOk()
            ->assertSeeHtml('fi-main-sidebar')
            ->assertSee(__('finance.report.title'))
            ->assertSee(Money::fromPaisa(5_000_000)->format());
    }

    public function test_each_branch_only_sees_its_own_totals_in_the_report(): void
    {
        $alpha = Branch::factory()->create(['code' => 'ALPHA', 'name' => 'Alpha Campus']);
        $beta = Branch::factory()->create(['code' => 'BETA', 'name' => 'Beta Campus']);

        $this->payment($alpha, 5_000_000);
        $this->payment($beta, 2_000_000);

        $this->actingAs($this->userWithRole('accountant', $alpha));
        app(BranchContext::class)->set($alpha->id);

        // The printed line names the branch as well as the dates.
        Livewire::test(FinanceReport::class)
            ->assertSee('for Alpha Campus')
            ->assertDontSee('for Beta Campus')
            ->assertSee(Money::fromPaisa(5_000_000)->format())
            ->assertDontSee(Money::fromPaisa(2_000_000)->format())
            ->assertDontSee(Money::fromPaisa(7_000_000)->format(), 'One branch\'s report must not add another branch to the total.');

        $this->actingAs($this->userWithRole('accountant', $beta));
        app(BranchContext::class)->set($beta->id);

        Livewire::test(FinanceReport::class)
            ->assertSee('for Beta Campus')
            ->assertSee(Money::fromPaisa(2_000_000)->format())
            ->assertDontSee(Money::fromPaisa(5_000_000)->format())
            ->assertDontSee(Money::fromPaisa(7_000_000)->format());

        // A super administrator reports on every branch until they pick one.
        app(BranchContext::class)->clear();
        $this->actingAs($this->userWithRole('super_admin', $alpha));

        Livewire::test(FinanceReport::class)
            ->assertSee('for all branches')
            ->assertSee(Money::fromPaisa(7_000_000)->format())
            ->set('branchId', (string) $beta->id)
            ->assertSee('for Beta Campus')
            ->assertSee(Money::fromPaisa(2_000_000)->format())
            ->assertDontSee(Money::fromPaisa(5_000_000)->format());
    }

    public function test_the_finance_report_page_needs_the_report_permission(): void
    {
        $branch = $this->branch();

        $this->actingAs($this->userWithRole('student', $branch));
        $this->assertFalse(FinanceReport::canAccess());

        $this->actingAs($this->userWithRole('accountant', $branch));
        $this->assertTrue(FinanceReport::canAccess());
    }

    private function branch(string $code = 'RCP'): Branch
    {
        return Branch::factory()->create(['code' => $code]);
    }

    private function userWithRole(string $role, Branch $branch): User
    {
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $user->assignRole($role);

        return $user;
    }

    public function test_an_instalment_invoice_can_refund_an_earlier_payment(): void
    {
        $branch = $this->branch();
        $invoice = $this->invoice($branch);
        $finance = app(FinanceService::class);
        $collector = $this->collector($branch);

        $first = $finance->recordPayment($invoice, amountPaisa: 3_000_000, method: PaymentMethod::Cash, collector: $collector, reference: 'INSTALMENT-1');
        $second = $finance->recordPayment($invoice, amountPaisa: 2_000_000, method: PaymentMethod::Cash, collector: $collector, reference: 'INSTALMENT-2');

        $requester = $this->userWithRole('accountant', $branch);
        $approver = $this->userWithRole('accountant', $branch);

        $this->actingAs($requester);
        app(BranchContext::class)->set($branch->id);

        $request = Livewire::test(ListInvoices::class)
            ->instance()
            ->getTable()
            ->getAction('requestRefund');

        $this->assertNotNull($request, 'The invoice table must offer a refund request.');

        $request->record($invoice)
            ->data([
                'payment_id' => (string) $first->id,
                'amount_rupees' => '10000',
                'reason' => 'Earlier instalment refunded',
            ])
            ->call();

        $refund = Refund::query()->sole();

        $this->assertSame($first->id, $refund->payment_id, 'The chosen instalment is refunded, not the latest one.');
        $this->assertSame(1_000_000, $refund->amount_paisa);

        $approved = $finance->approveRefund($refund, $approver);

        $this->assertSame($first->id, $approved->receipt?->payment_id, 'The credit note belongs to the refunded payment.');
        $this->assertSame(1_000_000, $invoice->fresh()->outstanding()->toPaisa());
        $this->assertSame($second->id, $invoice->payments()->latest('id')->value('id'), 'The later instalment is untouched.');
    }

    public function test_the_daily_close_matches_installments_after_a_refund_and_repayment(): void
    {
        $branch = $this->branch();
        $invoice = $this->invoice($branch, 1_200_000, 3);
        $finance = app(FinanceService::class);
        $requester = $this->userWithRole('accountant', $branch);
        $approver = $this->userWithRole('accountant', $branch);
        $finance->recordPayment($invoice, 400_000, PaymentMethod::Cash, $requester, reference: 'CASH');
        $online = $finance->recordPayment($invoice, 800_000, PaymentMethod::Gateway, reference: 'WEB', gatewayTxnId: 'WEB');
        $refund = $finance->requestRefund($online, 100_000, 'Partial refund', $requester);
        $stale = $refund->fresh();
        $finance->approveRefund($refund, $approver);

        $this->assertSame([400_000, 400_000, 300_000], $invoice->installments()->pluck('paid_paisa')->all());
        $this->assertSame(100_000, $finance->outstandingPaisaFor($invoice->enrollment));
        $this->assertSame(100_000, $finance->agingReport($invoice->enrollment)['current']);
        $this->assertSame(100_000, InstallmentAging::forBranch($branch->id, now())['total']['amount_paisa']);
        $report = LedgerReconciliation::reconcile((string) $branch->id);
        $this->assertFalse($report['any_variance']);
        $this->assertSame(1_200_000, $report['source_credits']['fee_revenue']);
        $this->assertSame(100_000, $report['source_credits']['refund']);
        $this->assertSame(100_000, $report['source_debits']['fee_revenue']);
        $finance->recordPayment($invoice, 100_000, PaymentMethod::Cash, $requester, reference: 'REPAY');
        $this->assertSame(0, $finance->outstandingPaisaFor($invoice->enrollment));
        $this->artisan('finance:reconcile --json')->assertSuccessful();
        $this->expectException(\InvalidArgumentException::class);
        $finance->approveRefund($stale, $approver);
    }

    public function test_an_unmatched_ledger_credit_is_reported_only_for_its_branch(): void
    {
        $branch = $this->branch();
        $other = $this->branch('OTHER');
        $payment = $this->payment($branch);
        LedgerEntry::create([
            'entry_date' => now()->toDateString(),
            'account' => LedgerAccount::FeeRevenue,
            'credit_paisa' => 123,
            'debit_paisa' => 0,
            'reference_type' => $payment->getMorphClass(),
            'reference_id' => $payment->id,
        ]);
        $this->assertFalse(LedgerReconciliation::reconcile((string) $other->id)['any_variance']);
        $report = LedgerReconciliation::reconcile((string) $branch->id);
        $this->assertTrue($report['any_variance']);
        $this->assertSame(123, $report['variances'][0]['credit_variance_paisa']);
        $this->artisan('finance:reconcile --json')->assertExitCode(1);
    }

    private function invoice(Branch $branch, int $totalPaisa = 5_000_000, int $count = 1): Invoice
    {
        $course = Course::factory()->create(['branch_id' => $branch->id, 'fee_total_paisa' => $totalPaisa]);

        FeeStructure::factory()->create([
            'course_id' => $course->id,
            'version' => 1,
            'total_paisa' => $totalPaisa,
            'effective_from' => now()->toDateString(),
        ]);

        $batch = Batch::factory()->create([
            'branch_id' => $branch->id,
            'course_id' => $course->id,
            'code' => 'RFD-'.$course->id,
            'capacity' => 20,
            'status' => 'planned',
        ]);

        $student = Student::factory()->create(['branch_id' => $branch->id, 'status' => 'active']);
        $enrollment = app(EnrollmentService::class)->enroll($student, $batch);

        $finance = app(FinanceService::class);
        $finance->assignFeeFor($enrollment);

        return $finance->generateInvoice($enrollment, installmentCount: $count);
    }

    private function payment(Branch $branch, int $totalPaisa = 5_000_000): Payment
    {
        $invoice = $this->invoice($branch, $totalPaisa);

        return app(FinanceService::class)->recordPayment(
            $invoice,
            amountPaisa: $totalPaisa,
            method: PaymentMethod::Cash,
            collector: $this->collector($branch),
            reference: 'CASH-'.$invoice->id,
        );
    }

    private function collector(Branch $branch): User
    {
        return User::factory()->create(['branch_id' => $branch->id]);
    }
}
