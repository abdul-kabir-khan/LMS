<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Filament\Resources\Batches\Pages\ListBatches;
use App\Modules\Academics\Filament\Resources\Courses\Pages\ListCourses;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\BranchMoveService;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Filament\Resources\Students\Pages\ListStudents;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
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

    public function test_a_move_from_a_stale_record_is_refused_once_the_lock_shows_the_target_branch(): void
    {
        $batch = Batch::factory()->create([
            'course_id' => Course::factory()->create(['branch_id' => $this->alpha->id])->id,
            'branch_id' => $this->alpha->id,
        ]);

        $this->actingAs($this->superAdmin);
        app(BranchContext::class)->set(null);

        // A concurrent move lands first; $batch stays the caller's stale copy.
        app(BranchMoveService::class)->move($batch, $this->beta);

        try {
            app(BranchMoveService::class)->move($batch, $this->beta);
            $this->fail('A move based on a stale copy should be refused.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                __('platform.branch.same_branch'),
                $exception->errors()['branch_id'][0] ?? null,
            );
        }

        $this->assertSame($this->beta->id, $batch->fresh()->branch_id);
    }

    public function test_the_move_action_is_wired_up_for_super_admins_and_hidden_from_branch_admins(): void
    {
        $course = Course::factory()->create(['branch_id' => $this->alpha->id]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($this->superAdmin);
        app(BranchContext::class)->set(null);

        Livewire::test(ListCourses::class)
            ->assertActionVisible(TestAction::make('moveToBranch')->table($course));

        $this->actingAs($this->branchAdmin);
        app(BranchContext::class)->set($this->alpha->id);

        Livewire::test(ListCourses::class)
            ->assertActionHidden(TestAction::make('moveToBranch')->table($course));
    }

    public function test_a_super_admin_can_run_the_move_action_from_the_course_table(): void
    {
        $course = Course::factory()->create([
            'branch_id' => $this->alpha->id,
            'code' => 'ACT-1',
            'slug' => 'act-1',
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($this->superAdmin);
        app(BranchContext::class)->set(null);

        Livewire::test(ListCourses::class)
            ->callAction(
                TestAction::make('moveToBranch')->table($course),
                data: ['branch_id' => $this->beta->id],
            );

        $this->assertSame($this->beta->id, $course->fresh()->branch_id);
    }

    public function test_the_table_action_can_move_a_course_with_its_batches(): void
    {
        $course = Course::factory()->create(['branch_id' => $this->alpha->id]);
        $batch = Batch::factory()->create([
            'course_id' => $course->id,
            'branch_id' => $this->alpha->id,
            'code' => 'ACT-B1',
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($this->superAdmin);
        app(BranchContext::class)->set(null);

        Livewire::test(ListCourses::class)
            ->callAction(
                TestAction::make('moveToBranch')->table($course),
                data: ['branch_id' => $this->beta->id, 'include_batches' => true],
            );

        $this->assertSame($this->beta->id, $course->fresh()->branch_id);
        $this->assertSame($this->beta->id, $batch->fresh()->branch_id);
    }

    public function test_the_batch_table_exposes_the_move_action_to_super_admins_only(): void
    {
        $batch = Batch::factory()->create([
            'branch_id' => $this->alpha->id,
            'code' => 'TBL-B1',
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Check the branch admin's view first: after the move the record is no
        // longer in their table at all.
        $this->actingAs($this->branchAdmin);
        app(BranchContext::class)->set($this->alpha->id);

        Livewire::test(ListBatches::class)
            ->assertActionHidden(TestAction::make('moveToBranch')->table($batch));

        $this->actingAs($this->superAdmin);
        app(BranchContext::class)->set(null);

        Livewire::test(ListBatches::class)
            ->assertActionVisible(TestAction::make('moveToBranch')->table($batch))
            ->callAction(
                TestAction::make('moveToBranch')->table($batch),
                data: ['branch_id' => $this->beta->id],
            );

        $this->assertSame($this->beta->id, $batch->fresh()->branch_id);
    }

    public function test_the_student_table_exposes_the_move_action_to_super_admins_only(): void
    {
        $student = Student::factory()->create([
            'branch_id' => $this->alpha->id,
            'last_name' => 'Movable',
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($this->branchAdmin);
        app(BranchContext::class)->set($this->alpha->id);

        Livewire::test(ListStudents::class)
            ->assertActionHidden(TestAction::make('moveToBranch')->table($student));

        $this->actingAs($this->superAdmin);
        app(BranchContext::class)->set(null);

        Livewire::test(ListStudents::class)
            ->assertActionVisible(TestAction::make('moveToBranch')->table($student))
            ->callAction(
                TestAction::make('moveToBranch')->table($student),
                data: ['branch_id' => $this->beta->id],
            );

        $this->assertSame($this->beta->id, $student->fresh()->branch_id);
    }

    public function test_a_course_moves_together_with_its_batches(): void
    {
        $course = Course::factory()->create([
            'branch_id' => $this->alpha->id,
            'code' => 'MOV-2',
            'slug' => 'mov-2',
        ]);

        $first = Batch::factory()->create([
            'course_id' => $course->id,
            'branch_id' => $this->alpha->id,
            'code' => 'MOV-B1',
        ]);

        $second = Batch::factory()->create([
            'course_id' => $course->id,
            'branch_id' => $this->alpha->id,
            'code' => 'MOV-B2',
        ]);

        $this->actingAs($this->superAdmin);
        app(BranchContext::class)->set(null);

        app(BranchMoveService::class)->move($course, $this->beta, includeBatches: true);

        $this->assertSame($this->beta->id, $course->fresh()->branch_id);
        $this->assertSame($this->beta->id, $first->fresh()->branch_id);
        $this->assertSame($this->beta->id, $second->fresh()->branch_id);

        $batchLog = AuditLog::query()
            ->where('entity_type', $first->getMorphClass())
            ->where('entity_id', (string) $first->getKey())
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($this->beta->id, $batchLog->after['branch_id'] ?? null);
    }

    public function test_a_course_cannot_move_with_batches_that_have_enrolments(): void
    {
        $course = Course::factory()->create(['branch_id' => $this->alpha->id]);
        $batch = Batch::factory()->create(['course_id' => $course->id, 'branch_id' => $this->alpha->id]);
        Enrollment::factory()->create(['batch_id' => $batch->id]);

        $this->actingAs($this->superAdmin);

        try {
            app(BranchMoveService::class)->move($course, $this->beta, includeBatches: true);
            $this->fail('A course with enrolled batches must not move.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch_id', $exception->errors());
        }

        $this->assertSame($this->alpha->id, $course->fresh()->branch_id);
        $this->assertSame($this->alpha->id, $batch->fresh()->branch_id, 'The move must be atomic.');
    }

    public function test_a_course_move_with_batches_is_refused_when_a_batch_code_collides(): void
    {
        $course = Course::factory()->create(['branch_id' => $this->alpha->id]);
        $batch = Batch::factory()->create([
            'course_id' => $course->id,
            'branch_id' => $this->alpha->id,
            'code' => 'COLLIDE-1',
        ]);

        Batch::factory()->create([
            'branch_id' => $this->beta->id,
            'code' => 'COLLIDE-1',
        ]);

        $this->actingAs($this->superAdmin);

        $this->expectException(ValidationException::class);

        app(BranchMoveService::class)->move($course, $this->beta, includeBatches: true);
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

    public function test_a_course_move_locks_its_batches_in_ascending_id_order(): void
    {
        $course = Course::factory()->create(['branch_id' => $this->alpha->id]);
        $first = Batch::factory()->create([
            'course_id' => $course->id,
            'branch_id' => $this->alpha->id,
            'code' => 'ORD-1',
        ]);
        $second = Batch::factory()->create([
            'course_id' => $course->id,
            'branch_id' => $this->alpha->id,
            'code' => 'ORD-2',
        ]);

        $this->actingAs($this->superAdmin);
        app(BranchContext::class)->set(null);

        $lockSql = $this->captureSql(
            fn () => app(BranchMoveService::class)->move($course, $this->beta, true),
            'from "batches"',
        );

        $this->assertNotNull($lockSql, 'No query locking the batches was issued.');
        $this->assertMatchesRegularExpression(
            '/order by "id" asc/',
            (string) $lockSql,
            'The batch lock query must order by id so concurrent moves cannot deadlock.',
        );

        $this->assertSame($this->beta->id, $first->fresh()->branch_id);
        $this->assertSame($this->beta->id, $second->fresh()->branch_id);
    }

    public function test_a_deadlock_inside_a_caller_transaction_is_a_retryable_validation_error(): void
    {
        $course = Course::factory()->create(['branch_id' => $this->alpha->id]);
        $batch = Batch::factory()->create([
            'course_id' => $course->id,
            'branch_id' => $this->alpha->id,
            'code' => 'NEST-1',
        ]);

        $this->actingAs($this->superAdmin);
        app(BranchContext::class)->set(null);

        // RefreshDatabase already wraps this test in a transaction, so the move is
        // nested and Laravel refuses to retry it.
        $connection = DB::connection();
        $dispatcher = $connection->getEventDispatcher();
        $thrown = false;

        $connection->listen(function (QueryExecuted $query) use (&$thrown): void {
            $sql = strtolower($query->sql);

            if ($thrown || ! str_contains($sql, 'from "batches"') || ! str_contains($sql, 'course_id')) {
                return;
            }

            $thrown = true;

            throw new QueryException(
                $query->connectionName,
                $query->sql,
                $query->bindings,
                new \PDOException('SQLSTATE[40P01]: deadlock detected'),
            );
        });

        try {
            app(BranchMoveService::class)->move($course, $this->beta, true);
            $this->fail('A deadlock in a nested transaction should not escape as an exception.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                __('platform.branch.concurrent_move'),
                $exception->errors()['branch_id'][0] ?? null,
            );
        } finally {
            $connection->unsetEventDispatcher();

            if ($dispatcher !== null) {
                $connection->setEventDispatcher($dispatcher);
            }
        }

        $this->assertSame($this->alpha->id, $course->fresh()->branch_id);
        $this->assertSame($this->alpha->id, $batch->fresh()->branch_id);
    }

    /**
     * Runs the move while recording the first query that mentions $needle.
     */
    private function captureSql(\Closure $run, string $needle): ?string
    {
        $connection = DB::connection();
        $dispatcher = $connection->getEventDispatcher();
        $captured = null;

        $connection->listen(function (QueryExecuted $query) use (&$captured, $needle): void {
            if ($captured === null && str_contains(strtolower($query->sql), $needle)) {
                $captured = $query->sql;
            }
        });

        try {
            $run();
        } finally {
            $connection->unsetEventDispatcher();

            if ($dispatcher !== null) {
                $connection->setEventDispatcher($dispatcher);
            }
        }

        return $captured;
    }

    public function test_a_trashed_course_cannot_be_moved(): void
    {
        $course = Course::factory()->create(['branch_id' => $this->alpha->id]);
        $course->delete();

        $this->actingAs($this->superAdmin);
        app(BranchContext::class)->set(null);

        $trashed = Course::withTrashed()->findOrFail($course->id);

        try {
            app(BranchMoveService::class)->move($trashed, $this->beta);
            $this->fail('A trashed course should not be movable.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                __('platform.branch.trashed'),
                $exception->errors()['branch_id'][0] ?? null,
            );
        }

        $this->assertSame($this->alpha->id, Course::withTrashed()->findOrFail($course->id)->branch_id);
    }

    public function test_a_trashed_batch_cannot_be_moved(): void
    {
        $batch = Batch::factory()->create([
            'course_id' => Course::factory()->create(['branch_id' => $this->alpha->id])->id,
            'branch_id' => $this->alpha->id,
        ]);
        $batch->delete();

        $this->actingAs($this->superAdmin);
        app(BranchContext::class)->set(null);

        $trashed = Batch::withTrashed()->findOrFail($batch->id);

        try {
            app(BranchMoveService::class)->move($trashed, $this->beta);
            $this->fail('A trashed batch should not be movable.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                __('platform.branch.trashed'),
                $exception->errors()['branch_id'][0] ?? null,
            );
        }

        $this->assertSame($this->alpha->id, Batch::withTrashed()->findOrFail($batch->id)->branch_id);
    }

    public function test_a_trashed_student_cannot_be_moved(): void
    {
        $student = Student::factory()->create(['branch_id' => $this->alpha->id]);
        $student->delete();

        $this->actingAs($this->superAdmin);
        app(BranchContext::class)->set(null);

        $trashed = Student::withTrashed()->findOrFail($student->id);

        try {
            app(BranchMoveService::class)->move($trashed, $this->beta);
            $this->fail('A trashed student should not be movable.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                __('platform.branch.trashed'),
                $exception->errors()['branch_id'][0] ?? null,
            );
        }

        $this->assertSame($this->alpha->id, Student::withTrashed()->findOrFail($student->id)->branch_id);
    }

    public function test_a_unique_index_collision_on_an_identifier_index_surfaces_as_the_validation_error(): void
    {
        $course = Course::factory()->create([
            'branch_id' => $this->alpha->id,
            'code' => 'DUP-1',
            'slug' => 'dup-1',
        ]);

        // Soft-deleted rows still occupy the unique index, but the guard query
        // cannot see them, so the move reaches the database and must be mapped.
        $trashed = Course::factory()->create([
            'branch_id' => $this->beta->id,
            'code' => 'DUP-1',
            'slug' => 'dup-1-trashed',
        ]);

        $trashed->delete();

        $this->actingAs($this->superAdmin);

        try {
            app(BranchMoveService::class)->move($course, $this->beta);
            $this->fail('The move should have collided with the trashed course.');
        } catch (ValidationException $exception) {
            $errors = $exception->errors();

            $this->assertArrayHasKey('branch_id', $errors);
            $this->assertStringContainsString('DUP-1', (string) ($errors['branch_id'][0] ?? ''));
        }

        $this->assertSame($this->alpha->id, $course->fresh()->branch_id);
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
