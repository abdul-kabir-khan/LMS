<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BranchScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(BranchContext::class)->clear();
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_queries_are_limited_to_the_active_branch(): void
    {
        $alpha = Branch::factory()->create(['code' => 'ALPHA']);
        $beta = Branch::factory()->create(['code' => 'BETA']);

        $alphaUser = User::factory()->create(['branch_id' => $alpha->id, 'email' => 'a@example.test']);
        User::factory()->create(['branch_id' => $beta->id, 'email' => 'b@example.test']);

        app(BranchContext::class)->set($alpha->id);

        $visible = User::query()->pluck('id');

        $this->assertCount(1, $visible, 'Branch scope must hide other branches\' users.');
        $this->assertSame([$alphaUser->id], $visible->all());
    }

    public function test_no_context_means_no_filter(): void
    {
        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();

        User::factory()->create(['branch_id' => $alpha->id]);
        User::factory()->create(['branch_id' => $beta->id]);

        $this->assertSame(2, User::query()->count());
    }

    public function test_creating_a_record_fills_the_branch_from_context(): void
    {
        $branch = Branch::factory()->create();

        app(BranchContext::class)->set($branch->id);

        $user = User::factory()->create(['branch_id' => null]);

        $this->assertSame($branch->id, $user->refresh()->branch_id);
    }

    public function test_the_bypass_returns_every_branch(): void
    {
        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();

        User::factory()->create(['branch_id' => $alpha->id]);
        User::factory()->create(['branch_id' => $beta->id]);

        app(BranchContext::class)->set($alpha->id);

        // @allow-cross-branch: test asserts the reviewed escape hatch works
        $all = User::withoutBranchScope(fn () => User::query()->count());

        $this->assertSame(2, $all);
    }

    public function test_run_without_scope_restores_the_previous_context(): void
    {
        $branch = Branch::factory()->create();
        $context = app(BranchContext::class);
        $context->set($branch->id);

        $seen = $context->runWithoutScope(fn () => $context->id());

        $this->assertNull($seen, 'Scope must be suspended inside the callback.');
        $this->assertSame($branch->id, $context->id(), 'Scope must be restored afterwards.');
    }

    public function test_a_branch_admin_cannot_see_users_outside_their_branch(): void
    {
        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();

        $own = User::factory()->create(['branch_id' => $alpha->id]);
        $foreign = User::factory()->create(['branch_id' => $beta->id]);

        app(BranchContext::class)->set($alpha->id);

        $this->assertNotNull(User::query()->find($own->id));
        $this->assertNull(User::query()->find($foreign->id), 'Cross-branch records must be unreachable.');
    }
}
