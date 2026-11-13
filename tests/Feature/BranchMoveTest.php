<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\BranchMoveService;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * The explicit branch move (the only way a record changes branch).
 */
final class BranchMoveTest extends TestCase
{
    use RefreshDatabase;

    private Branch $alpha;

    private Branch $beta;

    private User $superAdmin;

    private User $branchAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('institute.require_mfa', false);

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();

        $this->alpha = Branch::factory()->create(['code' => 'ALPHA', 'name' => 'Alpha Campus']);
        $this->beta = Branch::factory()->create(['code' => 'BETA', 'name' => 'Beta Campus']);

        $this->superAdmin = $this->userWithRole('super_admin', $this->alpha);
        $this->branchAdmin = $this->userWithRole('branch_admin', $this->alpha);
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_a_super_admin_can_move_a_course_and_the_move_is_audited(): void
    {
        $course = Course::factory()->create([
            'branch_id' => $this->alpha->id,
            'code' => 'MOV-1',
            'slug' => 'mov-1',
        ]);

        $this->actingAs($this->superAdmin);
        app(BranchContext::class)->set(null);

        app(BranchMoveService::class)->move($course, $this->beta);

        $this->assertSame($this->beta->id, $course->fresh()->branch_id);

        $log = AuditLog::query()
            ->where('entity_type', $course->getMorphClass())
            ->where('entity_id', (string) $course->getKey())
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($course->getMorphClass().'.updated', $log->action);
        $this->assertSame($this->alpha->id, $log->before['branch_id'] ?? null);
        $this->assertSame($this->beta->id, $log->after['branch_id'] ?? null);
    }

    public function test_a_course_with_batches_cannot_be_moved(): void
    {
        $course = Course::factory()->create(['branch_id' => $this->alpha->id]);
        Batch::factory()->create(['course_id' => $course->id, 'branch_id' => $this->alpha->id]);

        $this->actingAs($this->superAdmin);

        try {
            app(BranchMoveService::class)->move($course, $this->beta);
            $this->fail('A course with batches must not move.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch_id', $exception->errors());
        }

        $this->assertSame($this->alpha->id, $course->fresh()->branch_id);
    }

    public function test_a_batch_with_enrolments_cannot_be_moved(): void
    {
        $batch = Batch::factory()->create(['branch_id' => $this->alpha->id]);
        Enrollment::factory()->create(['batch_id' => $batch->id]);

        $this->actingAs($this->superAdmin);

        $this->expectException(ValidationException::class);

        app(BranchMoveService::class)->move($batch, $this->beta);
    }

    public function test_a_student_with_enrolments_cannot_be_moved(): void
    {
        $student = Student::factory()->create(['branch_id' => $this->alpha->id]);
        Enrollment::factory()->create(['student_id' => $student->id]);

        $this->actingAs($this->superAdmin);

        $this->expectException(ValidationException::class);

        app(BranchMoveService::class)->move($student, $this->beta);
    }

    public function test_a_move_that_would_duplicate_a_course_code_is_refused(): void
    {
        $moving = Course::factory()->create([
            'branch_id' => $this->alpha->id,
            'code' => 'SHARED-1',
            'slug' => 'shared-1',
        ]);

        Course::factory()->create([
            'branch_id' => $this->beta->id,
            'code' => 'SHARED-1',
            'slug' => 'shared-1-beta',
        ]);

        $this->actingAs($this->superAdmin);

        $this->expectException(ValidationException::class);

        app(BranchMoveService::class)->move($moving, $this->beta);
    }

    public function test_a_branch_admin_cannot_move_a_record(): void
    {
        $course = Course::factory()->create(['branch_id' => $this->alpha->id]);

        $this->actingAs($this->branchAdmin);

        $this->expectException(HttpException::class);

        app(BranchMoveService::class)->move($course, $this->beta);
    }

    private function userWithRole(string $role, Branch $branch): User
    {
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $user->assignRole($role);

        return $user;
    }
}
