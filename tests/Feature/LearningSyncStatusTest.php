<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Learning\Enums\LrnSyncState;
use App\Modules\Learning\Models\LrnCourseMapping;
use App\Modules\Learning\Models\LrnProgressSnapshot;
use App\Modules\Learning\Models\LrnUserMapping;
use App\Modules\Learning\Services\LearningSyncStatus;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Filament\Resources\Students\Pages\ListStudents;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Sync status per student and per enrolment (ROADMAP Phase 5).
 *
 * The state names the next thing that has to happen: claim the course, give the
 * student a Moodle account, wait for the push, or nothing. A branch actor must
 * not learn anything about another branch's student.
 */
final class LearningSyncStatusTest extends TestCase
{
    use RefreshDatabase;

    private Branch $alpha;

    private Branch $beta;

    private LearningSyncStatus $status;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('institute.require_mfa', false);

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();

        $this->alpha = Branch::factory()->create(['code' => 'ALPHA']);
        $this->beta = Branch::factory()->create(['code' => 'BETA']);

        $this->superAdmin = User::factory()->create(['branch_id' => $this->alpha->id]);
        $this->superAdmin->assignRole('super_admin');

        $this->status = app(LearningSyncStatus::class);
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_a_student_without_a_moodle_account_is_not_provisioned(): void
    {
        $student = Student::factory()->create(['branch_id' => $this->alpha->id]);

        $status = $this->status->forStudent($student);

        $this->assertSame(LrnSyncState::NotProvisioned, $status->state);
        $this->assertNull($status->moodleUserId);
    }

    public function test_a_linked_student_is_synced(): void
    {
        $student = Student::factory()->create(['branch_id' => $this->alpha->id]);

        $mapping = LrnUserMapping::recordForStudent((int) $student->id, 4242, $this->alpha->id);
        $mapping->markSynced();

        $status = $this->status->forStudent($student);

        $this->assertSame(LrnSyncState::Synced, $status->state);
        $this->assertSame(4242, $status->moodleUserId);
        $this->assertNotNull($status->pushedAt);
    }

    public function test_a_linked_but_unconfirmed_student_is_pending(): void
    {
        $student = Student::factory()->create(['branch_id' => $this->alpha->id]);
        LrnUserMapping::recordForStudent((int) $student->id, 4242, $this->alpha->id);

        $this->assertSame(LrnSyncState::Pending, $this->status->forStudent($student)->state);
    }

    public function test_an_enrolment_with_a_confirmed_push_carries_its_progress(): void
    {
        $enrollment = $this->enrollment(31, 4242);

        $enrollment->forceFill(['lms_synced_at' => now()])->save();

        LrnProgressSnapshot::recordForDay((int) $enrollment->id, [
            'completion_percent' => 40,
            'activities_completed' => 2,
            'activities_total' => 5,
            'course_grade' => 66.5,
            'last_access_at' => now()->subDay(),
        ]);

        $status = $this->status->forEnrollment($enrollment);

        $this->assertSame(LrnSyncState::Synced, $status->state);
        $this->assertSame(31, $status->moodleCourseId);
        $this->assertSame(4242, $status->moodleUserId);
        $this->assertSame(40, $status->completionPercent);
        $this->assertSame(66.5, $status->courseGrade);
        $this->assertNotNull($status->capturedAt);
        $this->assertNotNull($status->lastAccessAt);
    }

    public function test_a_mapped_enrolment_without_a_confirmed_push_is_pending(): void
    {
        $enrollment = $this->enrollment(31, 4242);

        $status = $this->status->forEnrollment($enrollment);

        $this->assertSame(LrnSyncState::Pending, $status->state);
        $this->assertSame(31, $status->moodleCourseId);
        $this->assertNull($status->capturedAt);
    }

    public function test_a_course_without_a_mapping_is_not_mapped(): void
    {
        $batch = $this->batch();
        $fee = $this->feeFor($batch);

        $enrollment = $this->enroll($batch, $fee);

        $this->assertSame(LrnSyncState::NotMapped, $this->status->forEnrollment($enrollment)->state);
    }

    public function test_a_mapped_enrolment_for_a_student_without_an_account_is_not_provisioned(): void
    {
        $batch = $this->batch();
        $fee = $this->feeFor($batch);

        $this->mapCourse($fee, '31', $batch->branch_id);

        $enrollment = $this->enroll($batch, $fee);

        $this->assertSame(LrnSyncState::NotProvisioned, $this->status->forEnrollment($enrollment)->state);
    }

    public function test_a_withdrawn_enrolment_shows_access_removed(): void
    {
        $enrollment = $this->enrollment(31, 4242);
        $enrollment->forceFill(['lms_synced_at' => now(), 'status' => EnrollmentStatus::Withdrawn])->save();

        $this->assertSame(LrnSyncState::Revoked, $this->status->forEnrollment($enrollment)->state);
    }

    public function test_another_branch_cannot_read_a_student_or_enrolment(): void
    {
        $enrollment = $this->enrollment(31, 4242);
        $student = $enrollment->student;

        app(BranchContext::class)->set($this->beta->id);

        $refusals = 0;

        foreach ([
            fn () => $this->status->forStudent($student),
            fn () => $this->status->forEnrollment($enrollment),
        ] as $read) {
            try {
                $read();
            } catch (ModelNotFoundException) {
                $refusals++;
            }
        }

        $this->assertSame(2, $refusals, 'Another branch must not read this record.');
    }

    public function test_the_student_list_shows_the_moodle_badge(): void
    {
        $student = Student::factory()->create(['branch_id' => $this->alpha->id]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($this->superAdmin);

        Livewire::test(ListStudents::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$student->id])
            ->assertSee(__('learning.sync.state.not_provisioned'));
    }

    /**
     * An active enrolment whose course is mapped and whose student has a
     * Moodle account, but which nothing has confirmed as pushed.
     */
    private function enrollment(int $moodleCourseId, int $moodleUserId): Enrollment
    {
        $batch = $this->batch();
        $fee = $this->feeFor($batch);

        $this->mapCourse($fee, (string) $moodleCourseId, $batch->branch_id);

        $enrollment = $this->enroll($batch, $fee);

        LrnUserMapping::recordForStudent((int) $enrollment->student_id, $moodleUserId, $batch->branch_id);

        return $enrollment;
    }

    private function enroll(Batch $batch, FeeStructure $fee): Enrollment
    {
        return Enrollment::factory()->create([
            'batch_id' => $batch->id,
            'branch_id' => $batch->branch_id,
            'student_id' => Student::factory()->create(['branch_id' => $batch->branch_id])->id,
            'fee_structure_id' => $fee->id,
            'status' => EnrollmentStatus::Active,
        ]);
    }

    private function batch(): Batch
    {
        $course = Course::factory()->create(['branch_id' => $this->alpha->id]);

        return Batch::factory()->create([
            'branch_id' => $this->alpha->id,
            'course_id' => $course->id,
        ]);
    }

    private function feeFor(Batch $batch): FeeStructure
    {
        return FeeStructure::factory()->create(['course_id' => $batch->course_id]);
    }

    private function mapCourse(FeeStructure $fee, string $moodleCourseId, int $branchId): LrnCourseMapping
    {
        return LrnCourseMapping::create([
            'branch_id' => $branchId,
            'ims_fee_structure_id' => $fee->id,
            'moodle_course_id' => $moodleCourseId,
            'sync_status' => 'succeeded',
        ]);
    }
}
