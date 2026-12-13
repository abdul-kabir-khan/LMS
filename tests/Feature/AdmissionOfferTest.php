<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Admissions\Actions\IssueAdmissionOfferAction;
use App\Modules\Admissions\Actions\RecordAdmissionDecisionAction;
use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Enums\DecisionOutcome;
use App\Modules\Admissions\Enums\DecisionReason;
use App\Modules\Admissions\Jobs\ExpireOffers;
use App\Modules\Admissions\Models\AdmissionDecision;
use App\Modules\Admissions\Models\Application;
use App\Modules\Admissions\Models\Offer;
use App\Modules\Admissions\Notifications\ApplicationDecisionNotification;
use App\Modules\Admissions\Notifications\OfferIssuedNotification;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdmissionOfferTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $applicantUser;

    private User $officer;

    private Course $course;

    private Application $application;

    private int $batchSequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // Laravel no longer skips request forgery checks for unit tests, and
        // these tests post the applicant's answer as a real form.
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

        $this->course = Course::factory()->published()->create([
            'branch_id' => $this->branch->id,
            'code' => 'DIT-101',
            'name' => 'Diploma in Information Technology',
            'slug' => 'dit-101',
        ]);

        $this->application = $this->applicationFor($this->applicantUser);

        $this->officer = User::factory()->create([
            'branch_id' => $this->branch->id,
        ]);

        $this->officer->assignRole('admission_officer');

        Notification::fake();
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_issuing_an_offer_moves_the_application_and_notifies_the_applicant(): void
    {
        $offer = $this->approve();

        $this->assertSame(ApplicationStatus::OfferIssued, $this->application->refresh()->status);
        $this->assertTrue($offer->seat_held);
        $this->assertTrue($offer->expires_at->isFuture());

        Notification::assertSentTo(
            $this->applicantUser,
            OfferIssuedNotification::class,
            fn (OfferIssuedNotification $notification): bool => str_contains(
                (string) $notification->toMail($this->applicantUser->refresh())->subject,
                'Diploma in Information Technology',
            ),
        );

        // The approval itself is emailed as well, before the offer goes out.
        Notification::assertSentToTimes($this->applicantUser, ApplicationDecisionNotification::class, 1);
    }

    public function test_offering_uses_the_institutes_default_expiry_window(): void
    {
        $offer = $this->approve();

        $expected = now()->addDays((int) config('institute.offer_expiry_days', 7));

        $this->assertLessThanOrEqual(60, abs($offer->expires_at->diffInSeconds($expected)), 'The deadline matches the default expiry window.');
    }

    public function test_an_application_that_is_not_approved_cannot_be_offered(): void
    {
        $this->expectException(ValidationException::class);

        try {
            app(IssueAdmissionOfferAction::class)->handle($this->application, $this->batch(), $this->officer);
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('application', $exception->errors());
            $this->assertSame(ApplicationStatus::Submitted, $this->application->refresh()->status);
            $this->assertSame(0, Offer::count());

            throw $exception;
        }
    }

    public function test_only_one_offer_can_be_recorded_for_an_application(): void
    {
        $this->approve();

        try {
            app(IssueAdmissionOfferAction::class)->handle($this->application->refresh(), $this->batch(), $this->officer);

            $this->fail('A second offer must not be issued.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('application', $exception->errors());
            $this->assertSame(1, Offer::where('application_id', $this->application->id)->count());
        }
    }

    public function test_a_batch_outside_the_application_course_is_refused(): void
    {
        $this->approveDecision();

        $otherCourse = Course::factory()->published()->create([
            'branch_id' => $this->branch->id,
            'code' => 'DIT-201',
            'name' => 'Software Development Workshops',
            'slug' => 'swd-201',
        ]);

        $wrongBatch = $this->batch(course: $otherCourse);

        try {
            app(IssueAdmissionOfferAction::class)->handle($this->application->refresh(), $wrongBatch, $this->officer);

            $this->fail('A batch for another course must not be offered.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('batch_id', $exception->errors());
            $this->assertSame(0, Offer::count());
        }
    }

    public function test_a_closed_batch_is_refused(): void
    {
        $this->approveDecision();

        $closedBatch = $this->batch(status: BatchStatus::Cancelled);

        try {
            app(IssueAdmissionOfferAction::class)->handle($this->application->refresh(), $closedBatch, $this->officer);

            $this->fail('A closed batch must not be offered.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('batch_id', $exception->errors());
            $this->assertSame(0, Offer::count());
        }
    }

    public function test_a_full_batch_is_refused(): void
    {
        $this->approveDecision();

        $fullBatch = $this->batch(capacity: 2);

        foreach ([1, 2] as $ignored) {
            Enrollment::factory()->create([
                'batch_id' => $fullBatch->id,
                'student_id' => Student::factory()->create(['branch_id' => $this->branch->id])->id,
                'branch_id' => $this->branch->id,
                'status' => EnrollmentStatus::Active,
            ]);
        }

        try {
            app(IssueAdmissionOfferAction::class)->handle($this->application->refresh(), $fullBatch, $this->officer);

            $this->fail('A full batch must not be offered.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('batch_id', $exception->errors());
            $this->assertSame(0, Offer::count());
        }
    }

    public function test_held_offers_count_against_batch_capacity(): void
    {
        $batch = $this->approve(capacity: 1)->batch;

        $this->assertNotNull($batch);

        $secondApplication = $this->applicationFor(User::factory()->create(['branch_id' => $this->branch->id]));

        app(RecordAdmissionDecisionAction::class)->handle(
            $secondApplication,
            DecisionOutcome::Approved,
            DecisionReason::MeetsRequirements,
            $this->officer,
        );

        try {
            app(IssueAdmissionOfferAction::class)->handle($secondApplication->refresh(), $batch, $this->officer);

            $this->fail('A batch whose only seat is already held must not be offered.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('batch_id', $exception->errors());
            $this->assertSame(1, Offer::count());
        }
    }

    public function test_answering_an_offer_is_read_back_before_it_is_posted(): void
    {
        $offer = $this->approve();

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.offer.confirm', ['offer' => $offer, 'answer' => 'decline']))
            ->assertOk()
            ->assertSee(__('admissions.offer.confirm.decline_body'))
            ->assertSee(route('applicant.offer.decline', $offer))
            ->assertSee(__('admissions.offer.confirm.cancel'));

        $offer->refresh();

        $this->assertTrue($offer->isPending(), 'Showing the page must not answer the offer.');
        $this->assertSame(ApplicationStatus::OfferIssued, $offer->application->refresh()->status);
    }

    public function test_the_confirmation_page_is_not_available_for_someone_elses_offer(): void
    {
        $offer = $this->approve();

        $this->actingAs(User::factory()->create(['branch_id' => $this->branch->id]))
            ->get(route('applicant.offer.confirm', ['offer' => $offer, 'answer' => 'accept']))
            ->assertNotFound();
    }

    public function test_the_confirmation_page_is_not_offered_once_the_offer_is_gone(): void
    {
        $offer = $this->approve();
        $offer->forceFill(['expires_at' => now()->subDay()])->save();

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.offer.confirm', ['offer' => $offer, 'answer' => 'accept']))
            ->assertRedirect(route('applicant.status'))
            ->assertSessionHasErrors('offer');
    }

    public function test_the_status_page_renders_dates_on_the_applicants_clock(): void
    {
        $offer = $this->approve();

        // 02:30 UTC is 07:30 in Karachi, where the applicant's account lives.
        $offer->forceFill(['expires_at' => '2026-11-22 02:30:00'])->save();

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.status'))
            ->assertOk()
            ->assertSee('Nov 22, 2026, 7:30 AM')
            ->assertDontSee('2:30 AM');
    }

    public function test_the_status_page_renders_the_decision_date_on_the_applicants_clock(): void
    {
        app(RecordAdmissionDecisionAction::class)->handle(
            $this->application->refresh(),
            DecisionOutcome::Rejected,
            DecisionReason::NotEligible,
            $this->officer,
        );

        // Late evening in UTC is already the next day in Karachi.
        AdmissionDecision::query()->update(['decided_at' => '2026-11-20 21:00:00']);

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.status'))
            ->assertOk()
            ->assertSee('Nov 21, 2026')
            ->assertDontSee('Nov 20, 2026');
    }

    public function test_a_walk_in_cannot_take_the_last_held_seat_but_the_recipient_can(): void
    {
        $offer = $this->approve(capacity: 1);
        $student = Student::factory()->create(['branch_id' => $this->branch->id]);
        $this->assertSame(0, $offer->batch->remainingSeats());
        try {
            app(EnrollmentService::class)->enroll($student, $offer->batch);
            $this->fail('A walk-in took a held seat.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('batch_id', $exception->errors());
        }
        $this->actingAs($this->applicantUser)->post(route('applicant.offer.accept', $offer))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $offer->batch->activeEnrollments()->count());
        $this->assertFalse($offer->fresh()->seat_held);
    }

    public function test_the_applicant_can_accept_their_offer(): void
    {
        $offer = $this->approve();

        $this->actingAs($this->applicantUser)
            ->post(route('applicant.offer.accept', $offer))
            ->assertRedirect(route('applicant.status'))
            ->assertSessionHas('status', __('admissions.offer.answered'));

        $offer->refresh();

        $this->assertTrue($offer->isAccepted());
        $this->assertNull($offer->declined_at);
        $this->assertFalse($offer->seat_held, 'The enrollment owns the seat once conversion has run.');
        $this->assertSame(ApplicationStatus::Converted, $offer->application->refresh()->status);
    }

    public function test_the_applicant_can_decline_their_offer(): void
    {
        $offer = $this->approve();

        $this->actingAs($this->applicantUser)
            ->post(route('applicant.offer.decline', $offer))
            ->assertRedirect(route('applicant.status'))
            ->assertSessionHas('status', __('admissions.offer.answered'));

        $offer->refresh();

        $this->assertTrue($offer->isDeclined());
        $this->assertNull($offer->accepted_at);
        $this->assertFalse($offer->seat_held);
        $this->assertNotNull($offer->released_at);
        $this->assertSame(ApplicationStatus::Declined, $offer->application->refresh()->status);
    }

    public function test_the_status_page_explains_a_rejection_when_there_is_no_offer(): void
    {
        app(RecordAdmissionDecisionAction::class)->handle(
            $this->application->refresh(),
            DecisionOutcome::Rejected,
            DecisionReason::DocumentsIncomplete,
            $this->officer,
            'Please attach a clearer CNIC scan.',
            internalNotes: 'Applicant called about the deadline; keep this off their page.',
        );

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.status'))
            ->assertOk()
            ->assertSee(ApplicationStatus::Rejected->getLabel())
            ->assertSee(DecisionReason::DocumentsIncomplete->getLabel())
            ->assertSee(__('admissions.application.decided_on'))
            ->assertSee('Please attach a clearer CNIC scan.')
            ->assertDontSee('keep this off their page')
            ->assertDontSee(__('admissions.offer.applicant_heading'));
    }

    public function test_an_applicant_cannot_answer_someone_elses_offer(): void
    {
        $offer = $this->approve();
        $otherUser = User::factory()->create(['branch_id' => $this->branch->id]);

        $this->actingAs($otherUser)
            ->post(route('applicant.offer.accept', $offer))
            ->assertNotFound();

        $offer->refresh();

        $this->assertFalse($offer->isAccepted());
        $this->assertSame(ApplicationStatus::OfferIssued, $offer->application->refresh()->status);
    }

    public function test_an_applicant_cannot_answer_an_expired_offer(): void
    {
        $offer = $this->approve();
        $offer->forceFill(['expires_at' => now()->subDay()])->save();

        $this->actingAs($this->applicantUser)
            ->post(route('applicant.offer.accept', $offer))
            ->assertSessionHas('errors');

        $offer->refresh();

        $this->assertFalse($offer->isAccepted());
        $this->assertSame(ApplicationStatus::OfferIssued, $offer->application->refresh()->status);
    }

    public function test_the_expiry_job_releases_an_unanswered_deadline_and_moves_the_application_into_expired(): void
    {
        $offer = $this->approve();
        $offer->forceFill(['expires_at' => now()->subDay()])->save();

        $this->travelTo(now()->addMinute());
        app(ExpireOffers::class)->handle();
        $this->travelBack();

        $offer->refresh();

        $this->assertFalse($offer->seat_held);
        $this->assertSame(ApplicationStatus::Expired, $offer->application->refresh()->status);
    }

    public function test_the_expiry_job_ignores_offers_with_time_left(): void
    {
        $offer = $this->approve();

        app(ExpireOffers::class)->handle();

        $offer->refresh();

        $this->assertTrue($offer->seat_held);
        $this->assertSame(ApplicationStatus::OfferIssued, $offer->application->refresh()->status);
    }

    private function applicationFor(User $applicant): Application
    {
        return Application::query()->create([
            'branch_id' => $this->branch->id,
            'applicant_user_id' => $applicant->id,
            'course_id' => $this->course->id,
            'status' => ApplicationStatus::Submitted,
            'source' => 'web',
            'submitted_at' => now(),
        ]);
    }

    /** Approve the application and issue its offer. */
    private function approve(int $capacity = 10): Offer
    {
        $this->approveDecision();

        return $this->issue($capacity);
    }

    private function approveDecision(): void
    {
        app(RecordAdmissionDecisionAction::class)->handle(
            $this->application->refresh(),
            DecisionOutcome::Approved,
            DecisionReason::MeetsRequirements,
            $this->officer,
        );
    }

    private function issue(int $capacity = 10): Offer
    {
        return app(IssueAdmissionOfferAction::class)->handle(
            $this->application->refresh(),
            $this->batch(capacity: $capacity),
            $this->officer,
        );
    }

    private function batch(
        int $capacity = 10,
        BatchStatus $status = BatchStatus::Planned,
        ?Course $course = null,
    ): Batch {
        $this->batchSequence++;

        return Batch::factory()->create([
            'branch_id' => $this->branch->id,
            'course_id' => ($course ?? $this->course)->id,
            'code' => sprintf('B-2027-%02d', $this->batchSequence),
            'start_date' => now()->addWeek()->toDateString(),
            'capacity' => $capacity,
            'status' => $status,
            'mode' => CourseMode::Physical,
        ]);
    }
}
