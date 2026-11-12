<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();
    }

    private function userWithRole(string $role, ?int $branchId = null): User
    {
        $user = User::factory()->create(['branch_id' => $branchId]);
        $user->assignRole($role);

        return $user;
    }

    public function test_a_super_admin_may_manage_every_branch(): void
    {
        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();

        $superAdmin = $this->userWithRole('super_admin', $alpha->id);

        $this->assertTrue($superAdmin->can('view', $alpha));
        $this->assertTrue($superAdmin->can('view', $beta), 'Super admins act across branches.');
        $this->assertTrue($superAdmin->can('create', Branch::class));
    }

    public function test_a_branch_admin_is_limited_to_their_own_branch(): void
    {
        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();

        $branchAdmin = $this->userWithRole('branch_admin', $alpha->id);

        $this->assertTrue($branchAdmin->can('view', $alpha));
        $this->assertFalse($branchAdmin->can('view', $beta), 'Cross-branch reads must be denied.');
    }

    public function test_a_branch_admin_cannot_create_branches(): void
    {
        $alpha = Branch::factory()->create();
        $branchAdmin = $this->userWithRole('branch_admin', $alpha->id);

        $this->assertFalse($branchAdmin->can('create', Branch::class));
    }

    public function test_nobody_can_edit_their_own_account_through_the_policy(): void
    {
        $alpha = Branch::factory()->create();
        $branchAdmin = $this->userWithRole('branch_admin', $alpha->id);

        $this->assertFalse(
            $branchAdmin->can('update', $branchAdmin),
            'Self-editing is blocked so roles cannot be escalated.',
        );

        $colleague = User::factory()->create(['branch_id' => $alpha->id]);

        $this->assertTrue($branchAdmin->can('update', $colleague));
    }

    public function test_role_assignment_requires_the_role_permission(): void
    {
        $alpha = Branch::factory()->create();

        $coordinator = $this->userWithRole('course_coordinator', $alpha->id);
        $colleague = User::factory()->create(['branch_id' => $alpha->id]);

        $this->assertFalse(
            $coordinator->can('assignRole', $colleague),
            'Coordinators do not hold platform.role.manage.',
        );

        $branchAdmin = $this->userWithRole('branch_admin', $alpha->id);

        $this->assertTrue($branchAdmin->can('assignRole', $colleague));
    }

    public function test_staff_can_access_the_admin_panel_and_students_cannot(): void
    {
        $alpha = Branch::factory()->create();
        $panel = Filament::getPanel('admin');

        $this->assertTrue($this->userWithRole('branch_admin', $alpha->id)->canAccessPanel($panel));
        $this->assertFalse($this->userWithRole('student', $alpha->id)->canAccessPanel($panel));
    }

    public function test_a_suspended_staff_member_loses_panel_access(): void
    {
        $alpha = Branch::factory()->create();
        $user = $this->userWithRole('branch_admin', $alpha->id);
        $user->update(['status' => 'suspended']);

        $this->assertFalse($user->fresh()->canAccessPanel(Filament::getPanel('admin')));
    }
}
