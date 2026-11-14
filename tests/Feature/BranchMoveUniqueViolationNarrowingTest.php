<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\BranchMoveService;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Postgres-only integration tests for the narrowed unique-violation catch in
 * BranchMoveService.
 *
 * On Postgres the migration-created unique index names are stable; the catch
 * maps only those to the friendly identifier_taken validation error, so the same
 * collision that used to be a 500 now surfaces as a validation error.
 */
final class BranchMoveUniqueViolationNarrowingTest extends TestCase
{
    use DatabaseMigrations;

    private User $adult;

    private Branch $alpha;

    private Branch $beta;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Restricted to Postgres unique index names.');
        }

        config()->set('institute.require_mfa', false);

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();

        $this->alpha = Branch::factory()->create(['code' => 'ALPHA']);
        $this->beta = Branch::factory()->create(['code' => 'BETA']);

        $this->adult = User::factory()->create(['branch_id' => $this->alpha->id]);
        $this->adult->assignRole('super_admin');
    }

    public function test_a_trash_based_identifier_collision_returns_the_same_validation_error(): void
    {
        $course = $this->createCourse($this->alpha, ['code' => 'DUP-1', 'slug' => 'dup-1']);

        $this->createCourse($this->beta, ['code' => 'DUP-1', 'slug' => 'dup-1-trashed'])->delete();

        $this->actingAs($this->adult);
        app(BranchContext::class)->set(null);

        try {
            app(BranchMoveService::class)->move($course, $this->beta);
            $this->fail('The move should have collided with the trashed course.');
        } catch (ValidationException $error) {
            $this->assertSame(
                'The target branch already uses DUP-1.',
                $error->errors()['branch_id'][0] ?? null,
            );
            $this->assertSame($this->alpha->id, $course->fresh()->branch_id);
        }
    }

    public function test_a_collision_on_batch_code_returns_the_same_validation_error(): void
    {
        $batch = $this->createBatch($this->alpha, ['code' => 'B-1']);
        $this->createBatch($this->beta, ['code' => 'B-1'])->delete();

        $this->actingAs($this->adult);
        app(BranchContext::class)->set(null);

        try {
            app(BranchMoveService::class)->move($batch, $this->beta);
            $this->fail('The move should have collided with the trashed batch.');
        } catch (ValidationException $error) {
            $this->assertSame(
                'The target branch already uses B-1.',
                $error->errors()['branch_id'][0] ?? null,
            );
            $this->assertSame($this->alpha->id, $batch->fresh()->branch_id);
        }
    }

    public function test_a_collision_on_student_no_returns_the_same_validation_error(): void
    {
        $student = $this->createStudent($this->alpha, ['student_no' => 'STU-1']);
        $this->createStudent($this->beta, ['student_no' => 'STU-1'])->delete();

        $this->actingAs($this->adult);
        app(BranchContext::class)->set(null);

        try {
            app(BranchMoveService::class)->move($student, $this->beta);
            $this->fail('The move should have collided with the trashed student.');
        } catch (ValidationException $error) {
            $this->assertSame(
                'The target branch already uses STU-1.',
                $error->errors()['branch_id'][0] ?? null,
            );
            $this->assertSame($this->alpha->id, $student->fresh()->branch_id);
        }
    }

    private function createCourse(Branch $branch, array $overrides): Course
    {
        $fake = fake();

        return Course::factory()->create(array_merge([
            'code' => strtoupper('C-'.$fake->unique()->numerify('######')),
            'slug' => strtolower($fake->unique()->slug()),
            'name' => $fake->words(3, true),
            'branch_id' => $branch->id,
        ], $overrides));
    }

    private function createBatch(Branch $branch, array $overrides): Batch
    {
        $course = Course::factory()->create([
            'branch_id' => $branch->id,
            'code' => strtoupper('COURSE-'.fake()->unique()->numerify('######')),
            'slug' => strtolower(fake()->unique()->slug()),
        ]);

        return Batch::factory()->create(array_merge([
            'course_id' => $course->id,
            'branch_id' => $branch->id,
            'code' => strtoupper('B-'.fake()->unique()->numerify('######')),
        ], $overrides));
    }

    private function createStudent(Branch $branch, array $overrides): Student
    {
        $fake = fake();

        return Student::factory()->create(array_merge([
            'branch_id' => $branch->id,
            'student_no' => strtoupper('STU-'.$fake->unique()->numerify('######')),
            'first_name' => $fake->firstName(),
            'last_name' => $fake->lastName(),
        ], $overrides));
    }
}
