<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Course;
use App\Modules\Admissions\Actions\SubmitApplicationAction;
use App\Modules\Admissions\Enums\ApplicationDocumentType;
use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Models\Applicant;
use App\Modules\Admissions\Models\Application;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\File;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * The application form (FR-ADM-02, FR-ADM-03).
 *
 * Proves the things that would otherwise fail silently: only a verified applicant
 * reaches the form, only their own branch's published courses are offered, the
 * documents are stored privately with a checksum, and a second submission for the
 * same course inside 24 hours is refused.
 */
final class ApplicantApplicationTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $applicantUser;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        // Laravel no longer skips request forgery checks for unit tests, and
        // these tests submit the applicant's form as a real POST.
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();

        Storage::fake('local');
        config()->set('institute.documents_disk', 'local');

        $this->branch = Branch::factory()->create([
            'code' => (string) config('institute.default_branch_code'),
            'is_active' => true,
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

        $this->course = Course::factory()->published()->create([
            'branch_id' => $this->branch->id,
            'code' => 'DIT-101',
            'name' => 'Diploma in Information Technology',
            'slug' => 'dit-101',
        ]);
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_the_form_lists_the_published_courses_of_the_applicants_branch(): void
    {
        Course::factory()->create([
            'branch_id' => $this->branch->id,
            'name' => 'Draft Course',
            'is_published' => false,
        ]);

        $other = Branch::factory()->create(['is_active' => true]);
        Course::factory()->published()->create([
            'branch_id' => $other->id,
            'name' => 'Foreign Campus Course',
        ]);

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.application'))
            ->assertOk()
            ->assertSee('Diploma in Information Technology')
            ->assertDontSee('Draft Course')
            ->assertDontSee('Foreign Campus Course');
    }

    public function test_the_catalog_apply_link_carries_the_course_into_the_form(): void
    {
        $this->get(route('catalog.show', ['slug' => 'dit-101']))
            ->assertOk()
            ->assertSee(route('applicant.application', ['course' => $this->course->id]));

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.application', ['course' => $this->course->id]))
            ->assertOk()
            ->assertSee('value="'.$this->course->id.'" selected', false);
    }

    public function test_an_application_and_its_documents_are_stored(): void
    {
        $this->actingAs($this->applicantUser)
            ->post(route('applicant.application.store'), [
                'course_id' => $this->course->id,
                'photo' => UploadedFile::fake()->create('photo.pdf', 24, 'application/pdf'),
                'cnic' => UploadedFile::fake()->create('cnic.pdf', 32, 'application/pdf'),
            ])
            ->assertRedirect(route('applicant.status'));

        $application = Application::query()->firstOrFail();

        $this->assertSame($this->applicantUser->id, $application->applicant_user_id);
        $this->assertSame($this->course->id, $application->course_id);
        $this->assertSame($this->branch->id, $application->branch_id);
        $this->assertSame(ApplicationStatus::Submitted, $application->status);
        $this->assertNotNull($application->submitted_at);
        $this->assertSame(2, $application->documents()->count());

        $photo = $application->documents()
            ->where('document_type', ApplicationDocumentType::Photo->value)
            ->firstOrFail();

        $this->assertSame(64, strlen($photo->file->checksum), 'The checksum is a sha256 hash.');
        $this->assertSame('private', $photo->file->visibility);
        $this->assertSame('photo.pdf', $photo->file->original_name);
        $this->assertSame($photo->getMorphClass(), $photo->file->attachable_type);
        Storage::disk('local')->assertExists($photo->file->key);
    }

    public function test_a_second_application_for_the_same_course_within_a_day_is_refused(): void
    {
        $this->submit();

        $this->actingAs($this->applicantUser)
            ->post(route('applicant.application.store'), ['course_id' => $this->course->id])
            ->assertSessionHasErrors('course_id');

        $this->assertSame(1, Application::query()->count());
    }

    public function test_the_same_application_is_accepted_again_after_a_day(): void
    {
        $this->submit();

        Application::query()->update(['created_at' => now()->subDay()->subMinute()]);

        $this->submit();

        $this->assertSame(2, Application::query()->count());
    }

    public function test_a_second_course_can_be_applied_for_straight_away(): void
    {
        $second = Course::factory()->published()->create([
            'branch_id' => $this->branch->id,
            'code' => 'WEB-201',
            'name' => 'Web Development Fundamentals',
            'slug' => 'web-201',
        ]);

        $this->submit();

        $this->actingAs($this->applicantUser)
            ->post(route('applicant.application.store'), ['course_id' => $second->id])
            ->assertRedirect(route('applicant.status'));

        $this->assertSame(2, Application::query()->count());
    }

    public function test_a_course_from_another_branch_is_not_found(): void
    {
        $other = Branch::factory()->create(['is_active' => true]);
        $foreign = Course::factory()->published()->create(['branch_id' => $other->id]);

        $this->actingAs($this->applicantUser)
            ->post(route('applicant.application.store'), ['course_id' => $foreign->id])
            ->assertNotFound();

        $this->assertSame(0, Application::query()->count());
    }

    public function test_an_unpublished_course_cannot_be_applied_for(): void
    {
        $draft = Course::factory()->create([
            'branch_id' => $this->branch->id,
            'is_published' => false,
        ]);

        // The catalogue decides what is open, so a course it does not offer is
        // indistinguishable from one that does not exist.
        $this->actingAs($this->applicantUser)
            ->post(route('applicant.application.store'), ['course_id' => $draft->id])
            ->assertNotFound();

        $this->assertSame(0, Application::query()->count());
    }

    public function test_the_action_refuses_a_course_from_another_branch(): void
    {
        $other = Branch::factory()->create(['is_active' => true]);
        $foreign = Course::factory()->published()->create(['branch_id' => $other->id]);

        $this->expectException(ValidationException::class);

        app(SubmitApplicationAction::class)->handle($this->applicantUser, $foreign);
    }

    public function test_a_disallowed_file_type_is_refused(): void
    {
        $this->actingAs($this->applicantUser)
            ->post(route('applicant.application.store'), [
                'course_id' => $this->course->id,
                'photo' => UploadedFile::fake()->create('notes.php', 8, 'text/x-php'),
            ])
            ->assertSessionHasErrors('photo');

        $this->assertSame(0, Application::query()->count());
        $this->assertSame(0, File::query()->count());
    }

    public function test_an_oversized_document_is_refused(): void
    {
        $this->actingAs($this->applicantUser)
            ->post(route('applicant.application.store'), [
                'course_id' => $this->course->id,
                'transcript' => UploadedFile::fake()->create('transcript.pdf', 6000, 'application/pdf'),
            ])
            ->assertSessionHasErrors('transcript');

        $this->assertSame(0, Application::query()->count());
    }

    public function test_an_unverified_applicant_cannot_open_or_submit_the_form(): void
    {
        $this->applicantUser->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.application'))
            ->assertRedirect(route('verification.notice'));

        $this->actingAs($this->applicantUser)
            ->post(route('applicant.application.store'), ['course_id' => $this->course->id])
            ->assertRedirect(route('verification.notice'));

        $this->assertSame(0, Application::query()->count());
    }

    public function test_a_staff_account_without_an_applicant_profile_is_not_found(): void
    {
        $staff = User::factory()->create(['branch_id' => $this->branch->id]);

        $this->actingAs($staff)
            ->get(route('applicant.application'))
            ->assertNotFound();

        $this->actingAs($staff)
            ->post(route('applicant.application.store'), ['course_id' => $this->course->id])
            ->assertNotFound();
    }

    public function test_a_guest_cannot_reach_the_form(): void
    {
        $this->get(route('applicant.application'))->assertRedirect(route('login'));
    }

    public function test_the_status_page_shows_the_submitted_application(): void
    {
        $this->submit();

        $this->actingAs($this->applicantUser)
            ->get(route('applicant.status'))
            ->assertOk()
            ->assertSee('Diploma in Information Technology')
            ->assertSee(ApplicationStatus::Submitted->getLabel());
    }

    private function submit(): void
    {
        $this->actingAs($this->applicantUser)
            ->post(route('applicant.application.store'), ['course_id' => $this->course->id])
            ->assertRedirect(route('applicant.status'));
    }
}
