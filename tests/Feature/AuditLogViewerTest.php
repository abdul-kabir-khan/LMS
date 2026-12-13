<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The audit log viewer is a permission-gated screen with branch scoping
 * (SECURITY.md §3.2). Before this, the route sat behind an `admin` middleware
 * alias that was never registered, so every request died in the container.
 */
final class AuditLogViewerTest extends TestCase
{
    use RefreshDatabase;

    private Branch $alpha;

    private Branch $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();

        $this->alpha = Branch::factory()->create(['code' => 'LOG-A']);
        $this->beta = Branch::factory()->create(['code' => 'LOG-B']);
    }

    public function test_a_guest_is_sent_to_the_login_page(): void
    {
        $this->get(route('audit-logs.index'))->assertRedirect(route('login'));
    }

    public function test_a_role_without_the_permission_is_refused(): void
    {
        $instructor = $this->userWithRole('instructor', $this->alpha->id);

        $this->actingAs($instructor)
            ->get(route('audit-logs.index'))
            ->assertForbidden();
    }

    public function test_a_branch_admin_reads_only_their_own_branch(): void
    {
        $this->entry($this->alpha->id, 'alpha.only_action');
        $this->entry($this->beta->id, 'beta.only_action');
        $this->entry(null, 'institute.only_action');

        $admin = $this->userWithRole('branch_admin', $this->alpha->id);

        $this->actingAs($admin)
            ->get(route('audit-logs.index'))
            ->assertOk()
            ->assertSee('alpha.only_action')
            ->assertDontSee('beta.only_action')
            ->assertDontSee('institute.only_action', 'A branch admin must not read institute-level rows.');
    }

    public function test_an_institute_level_role_reads_every_branch(): void
    {
        $this->entry($this->alpha->id, 'alpha.only_action');
        $this->entry($this->beta->id, 'beta.only_action');
        $this->entry(null, 'institute.only_action');

        $owner = $this->userWithRole('institute_owner', $this->alpha->id);

        $this->actingAs($owner)
            ->get(route('audit-logs.index'))
            ->assertOk()
            ->assertSee('alpha.only_action')
            ->assertSee('beta.only_action')
            ->assertSee('institute.only_action');
    }

    public function test_action_filter_is_exact_and_stays_in_branch(): void
    {
        $this->entry($this->alpha->id, 'invoice.issued');
        $this->entry($this->alpha->id, 'invoice.paid');
        $this->entry($this->beta->id, 'invoice.issued');
        $this->actingAs($this->userWithRole('branch_admin', $this->alpha->id))
            ->get(route('audit-logs.index', ['action' => 'invoice.issued']))
            ->assertOk()
            ->assertDontSee('invoice.paid')
            ->assertViewHas('auditLogs', fn ($logs) => $logs->total() === 1 && $logs->first()->branch_id === $this->alpha->id);
    }

    public function test_the_search_filters_narrow_the_trail(): void
    {
        $this->entry($this->alpha->id, 'wanted.action');
        $this->entry($this->alpha->id, 'unwanted.action');

        $admin = $this->userWithRole('super_admin', $this->alpha->id);

        $this->actingAs($admin)
            ->get(route('audit-logs.index', ['actor_id' => '999999']))
            ->assertOk()
            ->assertDontSee('wanted.action');

        $this->actingAs($admin)
            ->get(route('audit-logs.index'))
            ->assertOk()
            ->assertSee('wanted.action')
            ->assertSee('unwanted.action');
    }

    private function entry(?int $branchId, string $action): AuditLog
    {
        return AuditLog::create([
            'action' => $action,
            'entity_type' => Branch::class,
            'entity_id' => $branchId === null ? null : (string) $branchId,
            'branch_id' => $branchId,
        ]);
    }

    private function userWithRole(string $role, ?int $branchId = null): User
    {
        $user = User::factory()->create(['branch_id' => $branchId]);
        $user->assignRole($role);

        return $user;
    }
}
