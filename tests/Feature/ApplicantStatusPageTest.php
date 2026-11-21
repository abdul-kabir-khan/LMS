<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Admissions\Actions\IssueAdmissionOfferAction;
use App\Modules\Admissions\Actions\RecordAdmissionDecisionAction;
use App\Modules\Admissions\Enums\ApplicationDocumentType;
use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Enums\DecisionOutcome;
use App\Modules\Admissions\Enums\DecisionReason;
use App\Modules\Admissions\Models\Application;
use App\Modules\Admissions\Models\ApplicationDocument;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\File;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * What the applicant's status page does beyond listing a status.
 *
 * Each test here stands for a way the page used to leave the applicant stuck:
 * documents they could not correct or see, a decision they could not act on, an
 * older application that vanished, an update nobody was told about.
 */
final class ApplicantStatusPageTest extends TestCase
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

        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();

        Storage::fake('local');
        Notification::fake();

        $this->branch = Branch::factory()->create([
            'code' => (string) config('institute.default_branch_code'),
            'is_active' => true,
        ]);

        $this->applicantUser = User::factory()->create([
            'email' => 'applicant@example.test',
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

        $this->application = $this->applicationFor($this->applicantUser, $this->course);

        $this->officer = User::factory()->create(['branch_id' => $this->branch->id]);
        $this->officer->assignRole('admission_officer');
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_the_applicant_sees_the_documents_they_sent_and_can_open_them(): void
    {
        $document = $this->attachDocument(ApplicationDocumentType::Cnic, 'cnic.pdf');

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.status'))
            ->assertOk()
            ->assertSee(ApplicationDocumentType::Cnic->getLabel())
            ->assertSee('cnic.pdf');

        // The signed link the page offers is the authorisation: it must open.
        $this->get(URL::temporarySignedRoute(
            'application-documents.download',
            now()->addMinutes(30),
            ['document' => $document->getKey()],
        ))->assertOk();
    }

    public function test_a_document_can_be_replaced_while_the_application_is_pending(): void
    {
        $this->attachDocument(ApplicationDocumentType::Cnic, 'cnic.pdf');

        $this->actingAs($this->applicantUser)
            ->post(route('applicant.documents.store', $this->application), [
                'document_type' => ApplicationDocumentType::Cnic->value,
                'document' => UploadedFile::fake()->create('cnic-new.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect(route('applicant.status'))
            ->assertSessionHas('status', __('admissions.application.document_replaced'));

        $document = $this->application->documents()->sole();

        $this->assertSame('cnic-new.pdf', $document->file?->original_name);
        $this->assertNull($document->verified_at, 'A replaced document needs re-checking.');
    }

    public function test_a_document_cannot_be_replaced_once_a_decision_exists(): void
    {
        $this->attachDocument(ApplicationDocumentType::Cnic, 'cnic.pdf');
        $this->decide(DecisionOutcome::Rejected, DecisionReason::DocumentsIncomplete);

        $this->actingAs($this->applicantUser)
            ->post(route('applicant.documents.store', $this->application), [
                'document_type' => ApplicationDocumentType::Cnic->value,
                'document' => UploadedFile::fake()->create('cnic-new.pdf', 20, 'application/pdf'),
            ])
            ->assertSessionHasErrors('document');

        $this->assertSame('cnic.pdf', $this->application->documents()->sole()->file?->original_name);
    }

    public function test_another_applicant_cannot_replace_a_document(): void
    {
        $this->attachDocument(ApplicationDocumentType::Cnic, 'cnic.pdf');

        $other = User::factory()->create([
            'branch_id' => $this->branch->id,
            'email_verified_at' => now(),
        ]);
        $other->assignRole('applicant');

        $this->actingAs($other)
            ->post(route('applicant.documents.store', $this->application), [
                'document_type' => ApplicationDocumentType::Cnic->value,
                'document' => UploadedFile::fake()->create('cnic-new.pdf', 20, 'application/pdf'),
            ])
            ->assertNotFound();
    }

    public function test_a_rejection_offers_a_way_to_apply_again(): void
    {
        $this->decide(DecisionOutcome::Rejected, DecisionReason::DocumentsIncomplete, 'The CNIC scan was unreadable.');

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.status'))
            ->assertOk()
            ->assertSee(__('admissions.decision.rejected_next_step'))
            ->assertSee(__('admissions.decision.apply_again'))
            ->assertSee(route('applicant.application'));
    }

    public function test_an_approval_without_an_offer_explains_what_happens_next(): void
    {
        $this->decide(DecisionOutcome::Approved, DecisionReason::MeetsRequirements);

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.status'))
            ->assertOk()
            ->assertSee(__('admissions.decision.approved_waiting'));
    }

    public function test_an_expired_offer_suggests_applying_again(): void
    {
        $this->decide(DecisionOutcome::Approved, DecisionReason::MeetsRequirements);

        $offer = app(IssueAdmissionOfferAction::class)->handle(
            $this->application->refresh(),
            $this->batch(),
            $this->officer,
        );

        $offer->forceFill(['expires_at' => now()->subDay()])->save();

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.status'))
            ->assertOk()
            ->assertSee(__('admissions.offer.expired_recovery'));
    }

    public function test_older_applications_are_listed_alongside_the_newest(): void
    {
        $second = Course::factory()->published()->create([
            'branch_id' => $this->branch->id,
            'code' => 'ACC-101',
            'name' => 'Computerised Accounting',
            'slug' => 'acc-101',
        ]);

        $this->applicationFor($this->applicantUser, $second);

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.status'))
            ->assertOk()
            ->assertSee(__('admissions.application.earlier_applications'))
            ->assertSee('Diploma in Information Technology')
            ->assertSee('Computerised Accounting');
    }

    public function test_the_page_reports_a_change_since_the_last_visit(): void
    {
        $this->actingAs($this->applicantUser)
            ->get(route('applicant.status'))
            ->assertOk()
            ->assertDontSee(__('admissions.application.updated_since_last_visit'));

        // Reading the page again without a change must not claim an update.
        $this->get(route('applicant.status'))
            ->assertDontSee(__('admissions.application.updated_since_last_visit'));

        $this->travel(2)->seconds();
        $this->application->forceFill(['status' => ApplicationStatus::UnderReview])->save();

        $this->get(route('applicant.status'))
            ->assertSee(__('admissions.application.updated_since_last_visit'));

        // Once seen, the marker clears itself.
        $this->get(route('applicant.status'))
            ->assertDontSee(__('admissions.application.updated_since_last_visit'));
    }

    public function test_a_decided_status_without_a_decision_row_says_so(): void
    {
        $this->application->forceFill(['status' => ApplicationStatus::Rejected])->save();

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.status'))
            ->assertOk()
            ->assertSee(__('admissions.application.decision_missing'));
    }

    private function applicationFor(User $applicant, Course $course): Application
    {
        return Application::query()->create([
            'branch_id' => $this->branch->id,
            'applicant_user_id' => $applicant->id,
            'course_id' => $course->id,
            'status' => ApplicationStatus::Submitted,
            'source' => 'web',
            'submitted_at' => now(),
        ]);
    }

    private function decide(
        DecisionOutcome $outcome,
        DecisionReason $reason,
        ?string $notes = null,
    ): void {
        app(RecordAdmissionDecisionAction::class)->handle(
            $this->application->refresh(),
            $outcome,
            $reason,
            $this->officer,
            notes: $notes,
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

    private function attachDocument(ApplicationDocumentType $type, string $name): ApplicationDocument
    {
        $file = File::query()->create([
            'disk' => 'local',
            'key' => 'application-documents/'.$this->application->id.'/'.$name,
            'original_name' => $name,
            'mime' => 'application/pdf',
            'size' => 12,
            'checksum' => hash('sha256', $name),
            'visibility' => 'private',
            'uploaded_by' => $this->applicantUser->id,
        ]);

        Storage::disk('local')->put($file->key, 'document bytes');

        /** @var ApplicationDocument $document */
        $document = $this->application->documents()->create([
            'file_id' => $file->id,
            'document_type' => $type,
        ]);

        return $document;
    }
}
