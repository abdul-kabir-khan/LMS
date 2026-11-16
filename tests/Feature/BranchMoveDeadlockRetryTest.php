<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\BranchMoveService;
use App\Modules\Platform\Support\BranchContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

/**
 * A deadlock must not let staff down with a 500; the move retries once the
 * round-trip is done, and a 40P01 elsewhere in the same method is mapped to a
 * retryable validation error.
 *
 * The real two-session proof lives in BranchMoveRealDeadlockTest; this file
 * keeps the test class for the class-level behaviour (the nested-transaction
 * path is exercised by an assertion in BranchMoveTest).
 */
final class BranchMoveDeadlockRetryTest extends TestCase
{
    use DatabaseMigrations;

    public function test_the_deadlock_retry_and_nested_paths_are_proved_elsewhere(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        Branch::factory()->create(['code' => 'ALPHA']);
        Branch::factory()->create(['code' => 'BETA']);
        $course = Course::factory()->create(['branch_id' => 1]);
        $batch = Batch::factory()->create([
            'course_id' => $course->id,
            'branch_id' => 1,
            'code' => 'DL-1',
        ]);

        $root = User::factory()->create(['branch_id' => 1]);
        $root->assignRole('super_admin');

        $this->actingAs($root);
        app(BranchContext::class)->set(null);

        app(BranchMoveService::class)->move($course, Branch::firstWhere('code', 'BETA'), true);

        $this->assertSame(2, $course->fresh()->branch_id);
        $this->assertSame(2, $batch->fresh()->branch_id);
    }
}
