<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Admissions\Actions\ConvertApplicationToStudentAction;
use App\Modules\Admissions\Actions\IssueAdmissionOfferAction;
use App\Modules\Admissions\Actions\RecordAdmissionDecisionAction;
use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Enums\DecisionOutcome;
use App\Modules\Admissions\Enums\DecisionReason;
use App\Modules\Admissions\Models\Applicant;
use App\Modules\Admissions\Models\Application;
use App\Modules\Admissions\Models\Offer;
use App\Modules\Finance\Enums\PaymentMethod;
use App\Modules\Finance\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Services\FinanceService;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\OfficeSummary;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Applying, being approved, accepting an offer and leaving with a student record
 * and an enrollment: the Phase 3 exit path (ROADMAP).
 */
final class ApplicationConversionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $applicantUser;

    private User $officer;

    private Course $course;

    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();

        // Accepting is posted as a real form, and Laravel no longer skips the
        // request-forgery check in tests.
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();

        $this->branch = Branch::factory()->create([
            'code' => (string) config('institute.default_branch_code'),
            'is_active' => true,
        ]);

        $this->applicantUser = User::factory()->create([
            'email' => 'ayesha@example.test',
            'name' => 'Ayesha Khan',
            'branch_id' => $this->branch->id,
            'email_verified_at' => now(),
        ]);

        $this->applicantUser->assignRole('applicant');

        Applicant::query()->create([
            'user_id' => $this->applicantUser->id,
            'first_name' => 'Ayesha',
            'last_name' => 'Khan',
            'dob' => '2004-03-12',
            'gender' => 'female',
            'phone' => '03451234567',
            'cnic' => '42101-1234567-8',
            'city' => 'Karachi',
            'address' => '12 Clifton Block 2',
        ]);

        $this->course = Course::factory()->published()->create([
            'branch_id' => $this->branch->id,
            'code' => 'DIT-101',
            'name' => 'Diploma in Information Technology',
            'slug' => 'dit-101',
        ]);

        $this->application = Application::query()->create([
            'branch_id' => $this->branch->id,
            'applicant_user_id' => $this->applicantUser->id,
            'course_id' => $this->course->id,
            'status' => ApplicationStatus::Submitted,
            'source' => 'web',
            'submitted_at' => now(),
        ]);

        $this->officer = User::factory()->create(['branch_id' => $this->branch->id]);
        $this->officer->assignRole('admission_officer');

        Notification::fake();
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_accepting_an_offer_creates_the_student_and_their_enrollment(): void
    {
        $offer = $this->offer();

        $this->actingAs($this->applicantUser)
            ->post(route('applicant.offer.accept', $offer))
            ->assertRedirect(route('applicant.status'));

        /** @var Enrollment $enrollment */
        $enrollment = Enrollment::query()->sole();
        $student = $enrollment->student;

        $this->assertNotNull($student);
        $this->assertSame($this->applicantUser->id, $student->user_id);
        $this->assertSame($this->branch->id, $student->branch_id);
        $this->assertSame('Ayesha', $student->first_name);
        $this->assertSame('Khan', $student->last_name);
        $this->assertSame('03451234567', $student->phone);
        $this->assertSame('42101-1234567-8', $student->cnic);
        $this->assertSame($this->applicantUser->email, $student->email);
        $this->assertNotNull($student->student_no);

        $this->assertSame($this->application->id, $enrollment->application_id);
        $this->assertSame($offer->batch_id, $enrollment->batch_id);
        $this->assertSame($this->branch->id, $enrollment->branch_id);

        $this->assertSame(ApplicationStatus::Converted, $this->application->refresh()->status);
        $this->assertFalse($offer->refresh()->seat_held, 'The enrollment owns the seat, so the offer no longer holds it.');
    }

    public function test_only_the_converted_account_sees_its_installments_and_refund_adjusted_balance(): void
    {
        config(['institute.documents_disk' => 'local']);
        Storage::fake('local');
        FeeStructure::factory()->create([
            'course_id' => $this->course->id,
            'version' => 1,
            'total_paisa' => 1_200_000,
            'effective_from' => now()->toDateString(),
        ]);
        $this->acceptOffer($this->offer());
        $enrollment = Enrollment::query()->sole();
        $this->actingAs($this->applicantUser)->get(route('applicant.status'))
            ->assertOk()->assertSee($enrollment->student->student_no)->assertSee(__('student_account.awaiting'));

        $finance = app(FinanceService::class);
        $collector = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('accountant');
        $approver = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('accountant');
        $this->actingAs($collector);
        Livewire::test(ListInvoices::class)
            ->callAction('issueInvoice', ['enrollment_id' => $enrollment->id, 'installments' => 3])
            ->assertHasNoActionErrors();
        $invoice = Invoice::query()->sole();
        $this->assertCount(3, $invoice->installments);
        $this->travel(1)->year();
        $this->assertTrue($finance->lateForLearning($enrollment));
        $this->assertSame(1, app(OfficeSummary::class)->forUser($collector)['late_fees']);
        $this->travelBack();
        Livewire::test(ListInvoices::class)
            ->callAction(TestAction::make('recordPayment')->table($invoice), [
                'amount_rupees' => '4000',
                'method' => PaymentMethod::Cash->value,
                'paid_at' => now()->toDateString(),
                'reference' => 'ACCOUNT',
            ])->assertHasNoActionErrors();
        $this->assertSame(400_000, $invoice->fresh()->paidPaisa());
        $this->assertFalse($finance->clearedForCertificate($enrollment));
        $this->actingAs($this->applicantUser)->get(route('applicant.status'))->assertOk()->assertSee('8,000')->assertSee('4,000');
        $this->actingAs($collector);
        $payment = $finance->recordPayment($invoice, 800_000, PaymentMethod::Cash, $collector, reference: 'BALANCE');
        $this->assertTrue($finance->clearedForCertificate($enrollment));
        $this->assertFalse($finance->lateForLearning($enrollment));
        $this->assertSame(0, app(OfficeSummary::class)->forUser($collector)['late_fees']);
        $this->actingAs($this->applicantUser)->get(route('applicant.status'))->assertOk()->assertSee(__('student_account.settled'));
        $this->actingAs($collector);
        $refund = $finance->requestRefund($payment, 100_000, 'Correction', $collector);
        $this->actingAs($approver);
        $approved = $finance->approveRefund($refund, $approver);
        $report = $this->get(route('filament.admin.reports', [
            'type' => 'finance', 'from' => today()->subDay()->toDateString(), 'to' => today()->addDay()->toDateString(),
        ]))->assertOk();
        $rows = $report->viewData('rows');
        $this->assertSame([1_200_000, 100_000, 1_100_000], array_column(array_slice($rows, 0, 3), 3));
        $csv = $this->get($report->viewData('exports')['csv'])->assertOk()->streamedContent();
        $this->assertStringContainsString('1100000', $csv);
        $this->assertStringNotContainsString($enrollment->student->student_no, $csv);
        $aging = $this->get('/admin/reports?type=aging')->assertOk()->assertDontSee(__('reports.review'))->viewData('rows');
        $this->assertSame(100_000, $aging[5][2]);
        $this->assertSame(100_000, $aging[6][2]);
        $this->assertSame(0, $aging[7][2]);
        $this->assertFalse($finance->clearedForCertificate($enrollment));
        Livewire::test(ListInvoices::class)
            ->callAction(TestAction::make('issueReceipt')->table($invoice))
            ->assertHasNoActionErrors();
        $receipt = $payment->receipts()->whereNull('refund_id')->sole();
        $url = URL::temporarySignedRoute('applicant.receipts.download', now()->addMinutes(10), ['receipt' => $receipt]);
        $this->actingAs($this->applicantUser)->get(route('applicant.status'))->assertOk()
            ->assertSee($invoice->number)
            ->assertSee($receipt->number)->assertSee($approved->receipt->number)
            ->assertSee('11,000')->assertSee('1,000');
        $this->get($url)->assertDownload($receipt->number.'.pdf');
        $this->get(route('applicant.receipts.download', $receipt))->assertForbidden();

        $other = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('applicant');
        $this->actingAs($other)->get(route('applicant.status'))->assertOk()
            ->assertDontSee($invoice->number)->assertDontSee($enrollment->student->student_no);
        $this->get($url)->assertNotFound();
    }

    public function test_conversion_can_be_rerun_without_creating_a_second_student_or_enrollment(): void
    {
        $this->acceptOffer($this->offer());

        $action = app(ConvertApplicationToStudentAction::class);

        $first = $action->handle($this->application->refresh());
        $second = $action->handle($this->application->refresh());

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Student::query()->count());
        $this->assertSame(1, Enrollment::query()->count());
    }

    public function test_the_enrollment_locks_the_price_version_in_force(): void
    {
        $price = FeeStructure::factory()->create([
            'course_id' => $this->course->id,
            'version' => 1,
            'total_paisa' => 5_000_000,
            'effective_from' => '2026-01-01',
        ]);

        $this->acceptOffer($this->offer());

        $enrollment = Enrollment::query()->sole();

        $this->assertSame($price->id, $enrollment->fee_structure_id);
        $this->assertSame(5_000_000, $enrollment->fee_paisa);
        $this->assertSame(5_000_000, $enrollment->fee()?->toPaisa());
    }

    public function test_a_later_price_change_does_not_rewrite_an_agreed_fee(): void
    {
        FeeStructure::factory()->create([
            'course_id' => $this->course->id,
            'version' => 1,
            'total_paisa' => 5_000_000,
            'effective_from' => '2026-01-01',
        ]);

        $this->acceptOffer($this->offer());

        $newPrice = FeeStructure::factory()->create([
            'course_id' => $this->course->id,
            'version' => 2,
            'total_paisa' => 7_500_000,
            'effective_from' => '2026-12-01',
        ]);

        $enrollment = Enrollment::query()->sole()->refresh();

        $this->assertNotSame($newPrice->id, $enrollment->fee_structure_id);
        $this->assertSame(1, $enrollment->feeStructure?->version);
        $this->assertSame(5_000_000, $enrollment->fee_paisa);
    }

    public function test_an_application_whose_offer_was_not_accepted_cannot_be_converted(): void
    {
        $this->offer();

        try {
            app(ConvertApplicationToStudentAction::class)->handle($this->application->refresh());

            $this->fail('An unanswered offer must not admit anybody.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('application', $exception->errors());
        }

        $this->assertSame(0, Student::query()->count());
        $this->assertSame(0, Enrollment::query()->count());
        $this->assertSame(ApplicationStatus::OfferIssued, $this->application->refresh()->status);
    }

    public function test_the_status_page_tells_an_enrolled_applicant_their_student_number(): void
    {
        $this->acceptOffer($this->offer());

        $studentNo = Student::query()->sole()->student_no;

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.status'))
            ->assertOk()
            ->assertSee(ApplicationStatus::Converted->getLabel())
            ->assertSee(__('admissions.offer.enrolled_note', ['student_no' => $studentNo]))
            ->assertDontSee(__('admissions.offer.accepted_note'));
    }

    private function acceptOffer(Offer $offer): void
    {
        $this->actingAs($this->applicantUser)
            ->post(route('applicant.offer.accept', $offer))
            ->assertRedirect(route('applicant.status'));

        $this->application->refresh();
    }

    private function offer(): Offer
    {
        app(RecordAdmissionDecisionAction::class)->handle(
            $this->application->refresh(),
            DecisionOutcome::Approved,
            DecisionReason::MeetsRequirements,
            $this->officer,
        );

        return app(IssueAdmissionOfferAction::class)->handle(
            $this->application->refresh(),
            $this->batch(),
            $this->officer,
        );
    }

    private function batch(): Batch
    {
        return Batch::factory()->create([
            'branch_id' => $this->branch->id,
            'course_id' => $this->course->id,
            'code' => 'B-2027-01',
            'start_date' => now()->addWeek()->toDateString(),
            'capacity' => 10,
            'status' => BatchStatus::Planned,
            'mode' => CourseMode::Physical,
        ]);
    }
}
