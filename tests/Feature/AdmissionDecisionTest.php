<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Course;
use App\Modules\Admissions\Actions\RecordAdmissionDecisionAction;
use App\Modules\Admissions\Enums\ApplicationDocumentType;
use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Enums\DecisionOutcome;
use App\Modules\Admissions\Enums\DecisionReason;
use App\Modules\Admissions\Models\AdmissionDecision;
use App\Modules\Admissions\Models\Applicant;
use App\Modules\Admissions\Models\Application;
use App\Modules\Admissions\Notifications\ApplicationDecisionNotification;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\File;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * The admissions review queue's decision (ROADMAP Phase 3).
 *
 * Proves the things that would otherwise fail silently: a decision moves the
 * application and emails the applicant exactly once, a second officer cannot
 * overwrite what the first told them, and the database — not just the action's
 * status check — refuses a duplicate decision row.
 */
final class AdmissionDecisionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $applicantUser;

    private User $officer;

    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();

        Storage::fake('local');

        $this->branch = Branch::factory()->create();

        $course = Course::factory()->published()->create([
            'branch_id' => $this->branch->id,
            'name' => 'Diploma in Information Technology',
        ]);

        $this->applicantUser = User::factory()->create([
            'name' => 'Ayesha Khan',
            'email' => 'ayesha@example.test',
            'branch_id' => $this->branch->id,
        ]);

        $this->applicantUser->assignRole('applicant');

        Applicant::create([
            'user_id' => $this->applicantUser->id,
            'first_name' => 'Ayesha',
            'last_name' => 'Khan',
            'phone' => '03001234567',
        ]);

        $this->officer = User::factory()->create(['branch_id' => $this->branch->id]);
        $this->officer->assignRole('admission_officer');

        $this->application = Application::query()->create([
            'branch_id' => $this->branch->id,
            'applicant_user_id' => $this->applicantUser->id,
            'course_id' => $course->id,
            'status' => ApplicationStatus::Submitted,
            'source' => 'web',
            'submitted_at' => now(),
        ]);

        Notification::fake();
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    private function decide(
        DecisionOutcome $outcome = DecisionOutcome::Approved,
        DecisionReason $reason = DecisionReason::MeetsRequirements,
        ?string $notes = null,
        ?User $officer = null,
        ?string $internalNotes = null,
    ): AdmissionDecision {
        return app(RecordAdmissionDecisionAction::class)->handle(
            $this->application,
            $outcome,
            $reason,
            $officer ?? $this->officer,
            notes: $notes,
            internalNotes: $internalNotes,
        );
    }

    public function test_approving_records_the_decision_and_moves_the_application_forward(): void
    {
        $decision = $this->decide();

        $this->assertSame(DecisionOutcome::Approved, $decision->decision);
        $this->assertSame(DecisionReason::MeetsRequirements, $decision->reason_code);
        $this->assertTrue($decision->decided_at->isToday());

        $application = $this->application->refresh();

        $this->assertSame(ApplicationStatus::Approved, $application->status);
        $this->assertSame($this->officer->id, $application->assigned_officer_id, 'The deciding officer owns the application.');
    }

    public function test_rejecting_stores_the_reason_code_and_the_officer_notes(): void
    {
        $this->decide(
            DecisionOutcome::Rejected,
            DecisionReason::DocumentsIncomplete,
            'The transcript photograph is unreadable.',
        );

        $decision = AdmissionDecision::query()->sole();

        $this->assertSame(DecisionReason::DocumentsIncomplete, $decision->reason_code);
        $this->assertSame('The transcript photograph is unreadable.', $decision->notes);
        $this->assertSame(ApplicationStatus::Rejected, $this->application->refresh()->status);
    }

    public function test_internal_notes_are_stored_but_never_emailed_to_the_applicant(): void
    {
        $decision = $this->decide(
            DecisionOutcome::Rejected,
            DecisionReason::NotEligible,
            'You may apply again for the next intake.',
            internalNotes: 'Applicant called twice; watch the phone number.',
        );

        $this->assertSame('You may apply again for the next intake.', $decision->notes);
        $this->assertSame('Applicant called twice; watch the phone number.', $decision->internal_notes);

        Notification::assertSentTo(
            $this->applicantUser,
            ApplicationDecisionNotification::class,
            function (ApplicationDecisionNotification $notification): bool {
                $body = implode("\n", $notification->toMail($this->applicantUser->refresh())->introLines);

                return str_contains($body, 'You may apply again for the next intake.')
                    && ! str_contains($body, 'Applicant called twice');
            },
        );
    }

    public function test_the_applicant_is_emailed_the_decision_and_its_reason(): void
    {
        $this->decide(DecisionOutcome::Rejected, DecisionReason::NotEligible, 'The course requires FSc.');

        Notification::assertSentTo(
            $this->applicantUser,
            ApplicationDecisionNotification::class,
            function (ApplicationDecisionNotification $notification): bool {
                $mail = $notification->toMail($this->applicantUser->refresh());

                $body = implode("\n", $mail->introLines);

                return str_contains((string) $mail->subject, 'Diploma in Information Technology')
                    && str_contains($body, __('admissions.decision_reason.not_eligible'))
                    && str_contains($body, 'The course requires FSc.');
            },
        );

        Notification::assertNotSentTo($this->officer, ApplicationDecisionNotification::class);
    }

    public function test_an_already_decided_application_cannot_be_decided_again(): void
    {
        $this->decide(DecisionOutcome::Rejected, DecisionReason::NotEligible);

        try {
            $this->decide(DecisionOutcome::Approved, DecisionReason::MeetsRequirements);
            $this->fail('A decided application must not be decided again.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('application', $exception->errors());
        }

        $this->assertSame(1, AdmissionDecision::query()->count(), 'Only the first decision may exist.');
        $this->assertSame(ApplicationStatus::Rejected, $this->application->refresh()->status, 'The first decision stands.');
        Notification::assertSentToTimes($this->applicantUser, ApplicationDecisionNotification::class, 1);
    }

    public function test_the_database_refuses_a_second_decision_row_even_without_the_status_check(): void
    {
        $this->decide();

        $this->expectException(UniqueConstraintViolationException::class);

        // Bypasses the action entirely: the unique index is the backstop when two
        // officers' transactions race past the status read.
        AdmissionDecision::query()->create([
            'application_id' => $this->application->id,
            'decision' => DecisionOutcome::Rejected,
            'reason_code' => DecisionReason::NotEligible,
            'decided_by' => $this->officer->id,
            'decided_at' => now(),
        ]);
    }

    public function test_a_reason_code_from_the_other_outcome_is_refused(): void
    {
        $this->expectException(ValidationException::class);

        $this->decide(DecisionOutcome::Approved, DecisionReason::DocumentsIncomplete);
    }

    public function test_an_application_that_is_not_awaiting_a_decision_cannot_be_decided(): void
    {
        $this->application->forceFill(['status' => ApplicationStatus::Draft])->save();

        try {
            $this->decide();
            $this->fail('Only submitted or in-review applications may be decided.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('application', $exception->errors());
        }

        $this->assertSame(0, AdmissionDecision::query()->count());
        Notification::assertNothingSent();
    }

    public function test_only_an_officer_in_the_applications_branch_with_the_decide_permission_may_decide(): void
    {
        $this->assertTrue($this->officer->can('decide', $this->application));

        $support = User::factory()->create(['branch_id' => $this->branch->id]);
        $support->assignRole('support');

        $this->assertTrue($support->can('view', $this->application), 'Support may read the queue.');
        $this->assertFalse($support->can('decide', $this->application), 'Support may not decide.');

        $otherBranch = Branch::factory()->create();
        $foreign = User::factory()->create(['branch_id' => $otherBranch->id]);
        $foreign->assignRole('admission_officer');

        $this->assertFalse($foreign->can('view', $this->application), 'Cross-branch reads must be denied.');
        $this->assertFalse($foreign->can('decide', $this->application), 'Cross-branch decisions must be denied.');

        $this->assertFalse($this->applicantUser->can('viewAny', Application::class), 'Applicants hold no panel permissions.');
    }

    public function test_an_application_document_is_served_only_over_a_signed_link(): void
    {
        $file = File::query()->create([
            'disk' => 'local',
            'key' => 'application-documents/'.$this->application->id.'/cnic.pdf',
            'original_name' => 'cnic.pdf',
            'mime' => 'application/pdf',
            'size' => 24,
            'checksum' => hash('sha256', 'cnic'),
            'visibility' => 'private',
            'uploaded_by' => $this->applicantUser->id,
        ]);

        Storage::disk('local')->put($file->key, 'cnic bytes');

        $document = $this->application->documents()->create([
            'file_id' => $file->id,
            'document_type' => ApplicationDocumentType::Cnic,
        ]);

        $this->get(URL::temporarySignedRoute(
            'application-documents.download',
            now()->addMinutes(10),
            ['document' => $document->id],
        ))
            ->assertOk()
            ->assertDownload('cnic.pdf');

        $this->get(route('application-documents.download', ['document' => $document->id]))
            ->assertForbidden();
    }
}
