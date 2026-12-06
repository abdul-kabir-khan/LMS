<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Course;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use stdClass;
use Tests\TestCase;

/**
 * Whose outbox rows an actor may see and act on is defined once, in
 * `Outbox::visibleTo()` and `OutboxPolicy` (SECURITY.md §3.3).
 *
 * The screen used to own the rule, and it treated anything that was not a
 * `User` as "see everything". These tests pin the central definition instead:
 * an unknown actor sees nothing, and an action is judged by the same scope as
 * the list.
 */
final class OutboxVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_an_actor_that_is_not_a_user_sees_nothing(): void
    {
        $branch = Branch::factory()->create();
        $this->job($branch);

        // A guest or a future token identity must not inherit "see everything".
        $this->assertSame(0, Outbox::query()->visibleTo(null)->count());
        $this->assertSame(0, Outbox::query()->visibleTo(new stdClass)->count());
    }

    public function test_a_branch_role_sees_only_its_branch_and_an_institute_role_sees_all(): void
    {
        $own = Branch::factory()->create();
        $foreign = Branch::factory()->create();

        $ownJob = $this->job($own);
        $this->job($foreign);

        $branchAdmin = $this->userWithRole('branch_admin', $own);

        $this->assertSame([$ownJob->id], Outbox::query()->visibleTo($branchAdmin)->pluck('id')->all());

        $this->assertCount(2, Outbox::query()->visibleTo($this->userWithRole('super_admin', $own))->get());

        // Staff without a branch see nothing rather than the rows nobody owns.
        $this->assertSame(0, Outbox::query()->visibleTo($this->userWithRole('branch_admin', null))->count());
    }

    public function test_retry_and_dismiss_follow_the_visibility_scope(): void
    {
        $own = Branch::factory()->create();
        $foreign = Branch::factory()->create();

        $ownJob = $this->job($own);
        $foreignJob = $this->job($foreign);
        $branchAdmin = $this->userWithRole('branch_admin', $own);

        $this->assertTrue(Gate::forUser($branchAdmin)->allows('retry', $ownJob));
        $this->assertTrue(Gate::forUser($branchAdmin)->allows('dismiss', $ownJob));

        // Same permission, different branch: refused by the policy itself, not
        // only by the screen's query.
        $this->assertTrue(Gate::forUser($branchAdmin)->denies('retry', $foreignJob));
        $this->assertTrue(Gate::forUser($branchAdmin)->denies('dismiss', $foreignJob));

        // The permission belongs to the sync, so a role without it cannot act
        // on its own branch's row.
        $this->assertTrue(Gate::forUser($this->userWithRole('instructor', $own))->denies('retry', $ownJob));

        // A finished row is not actionable even inside the actor's scope.
        $ownJob->forceFill(['state' => 'succeeded', 'dead_at' => null])->save();

        $this->assertTrue(Gate::forUser($branchAdmin)->denies('retry', $ownJob));
    }

    private function job(Branch $branch): Outbox
    {
        return Outbox::create([
            'entity_type' => Course::class,
            'entity_id' => 1,
            'branch_id' => $branch->id,
            'action' => 'sync_push',
            'state' => 'dead',
            'retry_count' => Outbox::MAX_ATTEMPTS,
            'dead_at' => now(),
            'idempotency_key' => 'visibility:'.Str::uuid(),
        ]);
    }

    private function userWithRole(string $role, ?Branch $branch): User
    {
        $user = User::factory()->create(['branch_id' => $branch?->id]);
        $user->assignRole($role);

        return $user;
    }
}
