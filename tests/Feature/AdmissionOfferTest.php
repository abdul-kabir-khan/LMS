<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Admissions\Actions\IssueAdmissionOfferAction;
use App\Modules\Admissions\Actions\RecordAdmissionDecisionAction;
use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Enums\DecisionOutcome;
use App\Modules\Admissions\Enums\DecisionReason;
use App\Modules\Admissions\Jobs\ExpireOffers;
use App\Modules\Admissions\Models\Application;
use App\Modules\Admissions\Models\Offer;
use App\Modules\Admissions\Notifications\ApplicationDecisionNotification;
use App\Modules\Admissions\Notifications\OfferIssuedNotification;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** @test */
final class AdmissionOfferTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $applicantUser;
    private User $officer;
    private Batch $batch;
    private Application $application;
    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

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
        ]);

        $this->applicantUser->assignRole('applicant');

        $this->course = Course::factory()->published()->create([
            'branch_id' => $this->branch->id,
            'code' => 'DIT-101',
            'name' => 'Diploma in Information Technology',
            'slug' => 'dit-101',
        ]);

        $this->batch = Batch::factory()->create([
            'branch_id' => $this->branch->id,
            'code' => 'B-2027-01',
            'course_id' => $this->course->id,
            'start_date' => now()->addWeek()->toDateString(),
            'capacity' => 10,
            'status' => BatchStatus::Planned,
        ]);

        $this->application = Application::query()->create([
            'branch_id' => $this->branch->id,
            'applicant_user_id' => $this->applicantUser->id,
            'course_id' => $this->course->id,
            'status' => ApplicationStatus::Approved,
            'source' => 'web',
            'submitted_at' => now(),
        ]);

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

    private function approve(?User $officer = null, int $capacity = 10): Offer
    {
        app(RecordAdmissionDecisionAction::class)->handle(
            $this->application,
            DecisionOutcome::Approved,
            DecisionReason::MeetsRequirements,
            $officer ?? $this->officer,
        );

        return $this->issue($officer, $capacity);
    }

    private function issue(?User $officer = null, int $capacity = 10): Offer
    {
        $batch = Batch::factory()->create([
            'branch_id' => $this->branch->id,
            'code' => $this->batch->code,
            'course_id' => $this->course->id,
            'start_date' => now()->addWeek()->toDateString(),
            'capacity' => $capacity,
            'status' => BatchStatus::Planned,
        ]);

        $this->application->forceFill(['status' => ApplicationStatus::Approved])->save();

        app(IssueAdmissionOfferAction::class)->handle(
            $this->application,
            $batch,
            $officer ?? $this->officer,
        );

        return Offer::where('application_id', $this->application->id)->firstOrFail();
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

        Notification::assertNotSentTo($this->applicantUser, ApplicationDecisionNotification::class);
    }

    public function test_offering_uses_the_institutes_default_expiry_window(): void
    {
        $offer = $this->approve();

        $expected = now()->addDays((int) config('institute.offer_expiry_days', 7))->endOfDay();

        $this->assertLessThanOrEqual(60, $offer->expires_at->diffInSeconds($expected), 'The deadline matches the default expiry window.');
    }

    public function test_an_application_that_is_not_approved_cannot_be_offered(): void
    {
        $this->application->forceFill(['status' => ApplicationStatus::Submitted])->save();

        $batch = Batch::factory()->create([
            'branch_id' => $this->branch->id,
            'code' => 'B-2027-02',
            'course_id' => $this->course->id,
            'start_date' => now()->addWeek()->toDateString(),
            'capacity' => 10,
            'status' => BatchStatus::Planned,
            'mode' => \App\Modules\Academics\Enums\CourseMode::Physical,
        ]);

        try {
            app(IssueAdmissionOfferAction::class)->handle(
                $this->application,
                $batch,
                $this->officer,
            );

            $this->fail('A non-approved application must not be issued.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('application', $e->errors());
            $this->assertSame(ApplicationStatus::Submitted, $this->application->refresh()->status);
        }
    }

    public function test_only_one_offer_can_be_recorded_for_an_application(): void
    {
        $this->approve();

        $batch = Batch::factory()->create([
            'branch_id' => $this->branch->id,
            'code' => 'B-2027-03',
            'course_id' => $this->course->id,
            'start_date' => now()->addWeek()->toDateString(),
            'capacity' => 10,
            'status' => BatchStatus::Planned,
            'mode' => \App\Modules\Academics\Enums\CourseMode::Physical,
        ]);

        try {
            app(IssueAdmissionOfferAction::class)->handle(
                $this->application,
                $batch,
                $this->officer,
            );

            $this->fail('A second offer must not be issued.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('application', $e->errors());
            $this->assertSame(1, Offer::where('application_id', $this->application->id)->count());
        }
    }

    public function test_a_batch_outside_the_application_course_or_campus_is_refused(): void
    {
        $otherCourse = Course::factory()->published()->create([
            'branch_id' => $this->branch->id,
            'code' => 'DIT-201',
            'name' => 'Software Development Workshops',
            'slug' => 'swd-201',
        ]);

        $wrongBatch = Batch::factory()->create([
            'branch_id' => $this->branch->id,
            'code' => 'B-2027-04',
            'course_id' => $otherCourse->id,
            'start_date' => now()->addWeek()->toDateString(),
            'capacity' => 10,
            'status' => BatchStatus::Planned,
            'mode' => \App\Modules\Academics\Enums\CourseMode::Physical,
        ]);

        try {
            app(IssueAdmissionOfferAction::class)->handle(
                $this->application,
                $wrongBatch,
                $this->officer,
            );

            $this->fail('A batch for another course must not be offered.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('batch_id', $e->errors());
        }
    }

    public function test_a_closed_batch_is_refused(): void
    {
        $closedBatch = Batch::factory()->create([
            'branch_id' => $this->branch->id,
            'code' => 'B-2027-05',
            'course_id' => $this->course->id,
            'start_date' => now()->addWeek()->toDateString(),
            'capacity' => 10,
            'status' => BatchStatus::Cancelled,
            'mode' => \App\Modules\Academics\Enums\CourseMode::Physical,
        ]);

        try {
            app(IssueAdmissionOfferAction::class)->handle(
                $this->application,
                $closedBatch,
                $this->officer,
            );

            $this->fail('A closed batch must not be offered.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('batch_id', $e->errors());
        }
    }

    public function test_a_full_batch_is_refused(): void
    {
        $this->application->forceFill(['status' => ApplicationStatus::Approved])->save();

        $fullBatch = Batch::factory()->create([
            'branch_id' => $this->branch->id,
            'code' => 'B-2027-06',
            'course_id' => $this->course->id,
            'start_date' => now()->addWeek()->toDateString(),
            'capacity' => 2,
            'status' => BatchStatus::Planned,
            'mode' => \App\Modules\Academics\Enums\CourseMode::Physical,
        ]);

        $student1 = Student::factory()->create(['branch_id' => $this->branch->id]);
        $enrollment1 = Enrollment::factory()->create([
            'batch_id' => $fullBatch->id,
            'student_id' => $student1->id,
            'branch_id' => $this->branch->id,
            'status' => \App\Modules\Academics\Enums\EnrollmentStatus::Active,
        ]);

        $student2 = Student::factory()->create(['branch_id' => $this->branch->id]);
        Enrollment::factory()->create([
            'batch_id' => $fullBatch->id,
            'student_id' => $student2->id,
            'branch_id' => $this->branch->id,
            'status' => \App\Modules\Academics\Enums\EnrollmentStatus::Active,
        ]);

        try {
            app(IssueAdmissionOfferAction::class)->handle(
                $this->application,
                $fullBatch,
                $this->officer,
            );

            $this->fail('A full batch must not be offered.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('batch_id', $e->errors());
            $this->assertSame(1, Offer::count());
        }
    }

    public function test_held_offers_count_against_batch_capacity(): void
    {
        $this->approve(capacity: 1);

        $secondApplication = Application::query()->create([
            'branch_id' => $this->branch->id,
            'applicant_user_id' => User::factory()->create(['branch_id' => $this->branch->id])->id,
            'course_id' => $this->course->id,
            'status' => ApplicationStatus::Approved,
            'source' => 'web',
            'submitted_at' => now(),
        ]);

        $otherBatch = Batch::factory()->create([
            'branch_id' => $this->branch->id,
            'code' => 'B-2027-07',
            'course_id' => $this->course->id,
            'start_date' => now()->addWeek()->toDateString(),
            'capacity' => 1,
            'status' => BatchStatus::Planned,
            'mode' => \App\Modules\Academics\Enums\CourseMode::Physical,
        ]);

        try {
            app(IssueAdmissionOfferAction::class)->handle(
                $secondApplication,
                $otherBatch,
                $this->officer,
            );

            $this->fail('A batch whose only seat is already held must not be offered.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('batch_id', $e->errors());
        }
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
        $this->assertTrue($offer->seat_held, 'Accepting keeps the seat held for conversion.');
        $this->assertSame(ApplicationStatus::Accepted, $offer->application->refresh()->status);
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
        $this->assertSame(ApplicationStatus::Declined, $offer->application->refresh()->status);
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

        $this->travelTo($offer->expires_at->copy()->addMinute());
        app(ExpireOffers::class)->handle();
        $this->travelBack();

        $offer->refresh();
        $this->assertFalse($offer->seat_held);
        $this->assertSame(ApplicationStatus::Expired, $offer->application->refresh()->status);
    }

    public function test_the_expiry_job_ignores_offers_with_time_left(): void
    {
        $offer = $this->approve();
        $originalSeatHeld = $offer->seat_held;

        app(ExpireOffers::class)->handle();
        $offer->refresh();

        $this->assertSame($originalSeatHeld, $offer->seat_held);
    }
}
