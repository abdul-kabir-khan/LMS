<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Learning\Models\LrnCourseMapping;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Claiming a Moodle course is the write path enrolment pushes depend on. */
final class CourseMappingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Laravel no longer skips request forgery checks for unit tests, and
        // this class posts the claim form.
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();
    }

    public function test_a_claim_made_through_the_screen_lets_the_next_enrolment_queue_a_push(): void
    {
        $batch = $this->batch();
        $fee = $this->feeFor($batch);
        $student = $this->student($batch->branch_id);

        // The form posts no branch: the controller takes it from the context.
        $this->actingAs($this->userWithRole('branch_admin', $batch->branch_id))
            ->post(route('learning.mappings.store'), [
                'ims_fee_structure_id' => $fee->id,
                'moodle_course_id' => '31',
                'moodle_category_code' => 'DIT',
            ])
            ->assertRedirect(route('learning.mappings.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('lrn_course_mappings', [
            'branch_id' => $batch->branch_id,
            'ims_fee_structure_id' => $fee->id,
            'moodle_course_id' => '31',
            'sync_status' => 'pending',
        ]);

        $enrollment = app(EnrollmentService::class)->enroll($student, $batch);

        $this->assertSame($fee->id, $enrollment->fee_structure_id);

        $row = Outbox::query()->sole();

        $this->assertSame('enrollment_push', $row->entity_type);
        $this->assertSame($enrollment->id, $row->entity_id);
        $this->assertSame('push', $row->action);
        $this->assertSame('31', $row->payload['moodle_course_id']);
    }

    public function test_a_role_without_the_mapping_permission_cannot_claim_a_course(): void
    {
        $batch = $this->batch();
        $fee = $this->feeFor($batch);

        $this->actingAs($this->userWithRole('instructor', $batch->branch_id))
            ->post(route('learning.mappings.store'), [
                'branch_id' => $batch->branch_id,
                'ims_fee_structure_id' => $fee->id,
                'moodle_course_id' => '31',
            ])
            ->assertForbidden();

        $this->assertSame(0, LrnCourseMapping::query()->count());
    }

    public function test_a_fee_structure_from_another_branch_cannot_be_claimed(): void
    {
        $mine = $this->batch();
        $theirs = $this->batch();

        $theirFee = $this->feeFor($theirs);

        $this->actingAs($this->userWithRole('branch_admin', $mine->branch_id))
            ->post(route('learning.mappings.store'), [
                'branch_id' => $mine->branch_id,
                'ims_fee_structure_id' => $theirFee->id,
                'moodle_course_id' => '31',
            ])
            ->assertSessionHasErrors('ims_fee_structure_id');

        $this->assertSame(
            0,
            LrnCourseMapping::query()->count(),
            'A fee structure may only be mapped by the branch that owns its course.',
        );
    }

    public function test_the_mapping_list_shows_only_the_actors_branch(): void
    {
        $mine = $this->batch();
        $theirs = $this->batch();

        $this->mapping($this->feeFor($mine), '3101', $mine->branch_id);
        $this->mapping($this->feeFor($theirs), '9202', $theirs->branch_id);

        $this->actingAs($this->userWithRole('branch_admin', $mine->branch_id))
            ->get(route('learning.mappings.index'))
            ->assertOk()
            ->assertSee('3101')
            ->assertDontSee('9202');
    }

    public function test_a_super_admin_still_sees_every_branch(): void
    {
        $alpha = $this->batch();
        $beta = $this->batch();

        $this->mapping($this->feeFor($alpha), '3101', $alpha->branch_id);
        $this->mapping($this->feeFor($beta), '9202', $beta->branch_id);

        $this->actingAs($this->userWithRole('super_admin', $alpha->branch_id))
            ->get(route('learning.mappings.index'))
            ->assertOk()
            ->assertSee('3101')
            ->assertSee('9202');
    }

    public function test_a_branch_admin_cannot_claim_a_mapping_for_another_branch(): void
    {
        $mine = $this->batch();
        $theirs = $this->batch();

        $mineFee = $this->feeFor($mine);

        // A branch the client names anyway is ignored, not trusted.
        $this->actingAs($this->userWithRole('branch_admin', $mine->branch_id))
            ->post(route('learning.mappings.store'), [
                'branch_id' => $theirs->branch_id,
                'ims_fee_structure_id' => $mineFee->id,
                'moodle_course_id' => '3101',
            ])
            ->AssertRedirect(route('learning.mappings.index'))
            ->assertSessionHasNoErrors();

        $mapping = LrnCourseMapping::query()->sole();

        $this->assertSame(
            $mine->branch_id,
            $mapping->branch_id,
            'A branch administrator claimed a mapping outside their own branch.',
        );
    }

    public function test_an_unscoped_actor_names_the_branch_when_claiming(): void
    {
        $batch = $this->batch();
        $fee = $this->feeFor($batch);

        $this->actingAs($this->userWithRole('super_admin'))
            ->post(route('learning.mappings.store'), [
                'branch_id' => $batch->branch_id,
                'ims_fee_structure_id' => $fee->id,
                'moodle_course_id' => '3101',
            ])
            ->assertRedirect(route('learning.mappings.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame($batch->branch_id, LrnCourseMapping::query()->sole()->branch_id);
    }

    public function test_the_create_form_shows_the_actors_branch_without_posting_it(): void
    {
        $mine = Branch::factory()->create(['name' => 'Central Campus']);
        Branch::factory()->create(['name' => 'Riverside Campus']);

        $this->actingAs($this->userWithRole('branch_admin', $mine->id))
            ->get(route('learning.mappings.create'))
            ->assertOk()
            ->assertSee('Central Campus')
            ->assertDontSee('Riverside Campus')
            ->assertDontSee('name="branch_id" type="hidden"', false);
    }

    public function test_a_super_admin_can_still_choose_the_branch_on_the_create_form(): void
    {
        $mine = Branch::factory()->create(['name' => 'Central Campus']);

        $this->actingAs($this->userWithRole('super_admin', $mine->id))
            ->get(route('learning.mappings.create'))
            ->assertOk()
            ->assertSee('name="branch_id" type="number"', false)
            ->assertDontSee('name="branch_id" type="hidden"', false);
    }

    // --- NEW: edit route tests ---

    public function test_a_branch_admin_can_access_the_edit_form(): void
    {
        $branch = $this->branch();
        $mapping = $this->mapping($this->feeFor($this->batch()), '3101', $branch->id);

        $this->actingAs($this->userWithRole('branch_admin', $branch->id))
            ->get(route('learning.mappings.edit', $mapping))
            ->assertOk()
            ->assertSee('Course mapping 3101');
    }

    public function test_a_branch_admin_cannot_access_another_branch_mapping_edit(): void
    {
        $mine = $this->batch();
        $foreign = $this->batch();

        $mapping = $this->mapping($this->feeFor($foreign), '9202', $foreign->branch_id);

        $this->actingAs($this->userWithRole('branch_admin', $mine->branch_id))
            ->get(route('learning.mappings.edit', $mapping))
            ->assertNotFound();
    }

    public function test_a_super_admin_can_access_any_mapping_edit(): void
    {
        $alpha = $this->batch();
        $beta = $this->batch();

        $mapping = $this->mapping($this->feeFor($alpha), '3101', $alpha->branch_id);

        $this->actingAs($this->userWithRole('super_admin', $alpha->branch_id))
            ->get(route('learning.mappings.edit', $mapping))
            ->assertOk()
            ->assertSee('Course mapping 3101');
    }

    // --- NEW: sync-status route tests ---

    public function test_a_branch_admin_can_update_sync_status_to_succeeded(): void
    {
        $branch = $this->branch();
        $mapping = $this->mapping($this->feeFor($this->batch()), '3101', $branch->id);

        $this->actingAs($this->userWithRole('branch_admin', $branch->id))
            ->patch(route('learning.mappings.sync-status', $mapping), [
                'sync_status' => 'succeeded',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Sync status updated.');

        $this->assertDatabaseHas('lrn_course_mappings', [
            'id' => $mapping->id,
            'sync_status' => 'succeeded',
        ]);
    }

    public function test_a_branch_admin_can_update_sync_status_to_failed_with_reason(): void
    {
        $branch = $this->branch();
        $mapping = $this->mapping($this->feeFor($this->batch()), '3101', $branch->id);

        $this->actingAs($this->userWithRole('branch_admin', $branch->id))
            ->patch(route('learning.mappings.sync-status', $mapping), [
                'sync_status' => 'failed',
                'reason' => 'Moodle API timeout',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Sync status updated.');

        $this->assertDatabaseHas('lrn_course_mappings', [
            'id' => $mapping->id,
            'sync_status' => 'failed',
        ]);
    }

    public function test_a_branch_admin_cannot_update_sync_status_without_permission(): void
    {
        $branch = $this->branch();
        $mapping = $this->mapping($this->feeFor($this->batch()), '3101', $branch->id);

        $this->actingAs($this->userWithRole('instructor', $branch->id))
            ->patch(route('learning.mappings.sync-status', $mapping), [
                'sync_status' => 'succeeded',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('lrn_course_mappings', [
            'id' => $mapping->id,
            'sync_status' => 'pending',
        ]);
    }

    public function test_a_super_admin_can_update_any_mapping_sync_status(): void
    {
        $alpha = $this->batch();
        $mapping = $this->mapping($this->feeFor($alpha), '3101', $alpha->branch_id);

        $this->actingAs($this->userWithRole('super_admin', $alpha->branch_id))
            ->patch(route('learning.mappings.sync-status', $mapping), [
                'sync_status' => 'failed',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Sync status updated.');

        $this->assertDatabaseHas('lrn_course_mappings', [
            'id' => $mapping->id,
            'sync_status' => 'failed',
        ]);
    }

    // --- Helpers ---

    private function branch(): Branch
    {
        return Branch::factory()->create();
    }

    private function batch(): Batch
    {
        $branch = Branch::factory()->create();
        $course = Course::factory()->create(['branch_id' => $branch->id]);

        return Batch::factory()->create([
            'branch_id' => $branch->id,
            'course_id' => $course->id,
        ]);
    }

    private function feeFor(Batch $batch): FeeStructure
    {
        return FeeStructure::factory()->create(['course_id' => $batch->course_id]);
    }

    private function mapping(FeeStructure $fee, string $moodleCourseId, int $branchId): LrnCourseMapping
    {
        return LrnCourseMapping::create([
            'branch_id' => $branchId,
            'ims_fee_structure_id' => $fee->id,
            'moodle_course_id' => $moodleCourseId,
            'sync_status' => 'pending',
        ]);
    }

    private function student(int $branchId)
    {
        return Student::factory()->create(['branch_id' => $branchId]);
    }

    private function userWithRole(string $role, ?int $branchId = null): User
    {
        $user = User::factory()->create(['branch_id' => $branchId]);
        $user->assignRole($role);

        return $user;
    }
}
