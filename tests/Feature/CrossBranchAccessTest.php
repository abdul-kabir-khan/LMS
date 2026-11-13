<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Academics\Models\Program;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cross-branch authorization over real HTTP (ROADMAP Phase 2.1, follow-up 2).
 *
 * BranchScopeTest proves the global scope filters queries in-process. These tests
 * prove the same thing through the staff panel: a branch admin who asks for
 * another branch's record by URL gets 404, not a page that happens to be missing
 * from their navigation.
 *
 * 404 (not 403) is deliberate: it keeps other branches' records indistinguishable
 * from records that do not exist, so IDs cannot be enumerated.
 */
final class CrossBranchAccessTest extends TestCase
{
    use RefreshDatabase;

    private Branch $alpha;

    private Branch $beta;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // Panel access is what is under test, not the TOTP challenge.
        config()->set('institute.require_mfa', false);

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();

        $this->alpha = Branch::factory()->create(['code' => 'ALPHA', 'name' => 'Alpha Campus']);
        $this->beta = Branch::factory()->create(['code' => 'BETA', 'name' => 'Beta Campus']);

        $this->admin = $this->userWithRole('branch_admin', $this->alpha);
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_student_pages_reject_another_branch(): void
    {
        $own = Student::factory()->create([
            'branch_id' => $this->alpha->id,
            'first_name' => 'Ayesha',
            'last_name' => 'Ownbranch',
        ]);

        $foreign = Student::factory()->create([
            'branch_id' => $this->beta->id,
            'first_name' => 'Bilal',
            'last_name' => 'Foreignbranch',
        ]);

        $this->actingAs($this->admin)
            ->get("/admin/students/{$own->id}/edit")
            ->assertOk();

        $this->actingAs($this->admin)
            ->get("/admin/students/{$foreign->id}/edit")
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->get('/admin/students')
            ->assertOk()
            ->assertSee('Ownbranch')
            ->assertDontSee('Foreignbranch');
    }

    public function test_course_pages_reject_another_branch(): void
    {
        $own = Course::factory()->create([
            'branch_id' => $this->alpha->id,
            'name' => 'Alpha Networking Course',
        ]);

        $foreign = Course::factory()->create([
            'branch_id' => $this->beta->id,
            'name' => 'Beta Secret Course',
        ]);

        $this->actingAs($this->admin)->get("/admin/courses/{$own->id}/edit")->assertOk();
        $this->actingAs($this->admin)->get("/admin/courses/{$foreign->id}/edit")->assertNotFound();

        $this->actingAs($this->admin)
            ->get('/admin/courses')
            ->assertOk()
            ->assertSee('Alpha Networking Course')
            ->assertDontSee('Beta Secret Course');
    }

    public function test_programs_are_shared_across_branches_by_design(): void
    {
        // Programs belong to the institute, not a branch (see the Program model),
        // so a branch admin legitimately sees every program. Courses are the
        // branch-scoped layer, covered above.
        $program = Program::factory()->create(['name' => 'Shared Program']);

        $this->actingAs($this->admin)
            ->get("/admin/programs/{$program->id}/edit")
            ->assertOk();
    }

    public function test_batch_pages_reject_another_branch(): void
    {
        $own = Batch::factory()->create([
            'branch_id' => $this->alpha->id,
            'code' => 'ALPHA-B1',
        ]);

        $foreign = Batch::factory()->create([
            'branch_id' => $this->beta->id,
            'code' => 'BETA-B1',
        ]);

        $this->actingAs($this->admin)->get("/admin/batches/{$own->id}/edit")->assertOk();
        $this->actingAs($this->admin)->get("/admin/batches/{$foreign->id}/edit")->assertNotFound();

        $this->actingAs($this->admin)
            ->get('/admin/batches')
            ->assertOk()
            ->assertSee('ALPHA-B1')
            ->assertDontSee('BETA-B1');
    }

    public function test_the_fee_structure_list_rejects_another_branch(): void
    {
        // Fee structures are append-only (ADR-013), so there is no edit page to
        // probe; the list is the exposure. They are scoped through their course.
        $ownCourse = Course::factory()->create([
            'branch_id' => $this->alpha->id,
            'code' => 'ALPHA-C1',
        ]);

        $foreignCourse = Course::factory()->create([
            'branch_id' => $this->beta->id,
            'code' => 'BETA-C1',
        ]);

        FeeStructure::factory()->create(['course_id' => $ownCourse->id]);
        FeeStructure::factory()->create(['course_id' => $foreignCourse->id]);

        // Branch admins do not hold finance.fee_structure.manage; the accountant does.
        $this->actingAs($this->userWithRole('accountant', $this->alpha))
            ->get('/admin/fee-structures')
            ->assertOk()
            ->assertSee('ALPHA-C1')
            ->assertDontSee('BETA-C1');
    }

    public function test_user_pages_reject_another_branch(): void
    {
        $own = User::factory()->create([
            'branch_id' => $this->alpha->id,
            'name' => 'Alpha Colleague',
        ]);

        $foreign = User::factory()->create([
            'branch_id' => $this->beta->id,
            'name' => 'Beta Colleague',
        ]);

        $this->actingAs($this->admin)->get("/admin/users/{$own->id}/edit")->assertOk();
        $this->actingAs($this->admin)->get("/admin/users/{$foreign->id}/edit")->assertNotFound();

        $this->actingAs($this->admin)
            ->get('/admin/users')
            ->assertOk()
            ->assertDontSee('Beta Colleague');
    }

    public function test_branch_pages_deny_another_branch(): void
    {
        // A branch record is the one resource a branch admin may read but not
        // cross, so the policy refuses with 403 rather than hiding the target.
        $this->actingAs($this->admin)
            ->get("/admin/branches/{$this->beta->id}/edit")
            ->assertForbidden();
    }

    public function test_a_super_admin_can_open_any_branches_record(): void
    {
        $foreign = Student::factory()->create([
            'branch_id' => $this->beta->id,
            'last_name' => 'Foreignbranch',
        ]);

        $superAdmin = $this->userWithRole('super_admin', $this->alpha);

        // The same URL that 404s for a branch admin must work here, so the
        // assertions above fail on scoping rather than a broken route.
        $this->actingAs($superAdmin)
            ->get("/admin/students/{$foreign->id}/edit")
            ->assertOk();
    }

    public function test_a_guest_is_sent_to_the_login_page(): void
    {
        $student = Student::factory()->create(['branch_id' => $this->alpha->id]);

        $this->get("/admin/students/{$student->id}/edit")
            ->assertRedirect('/admin/login');
    }

    public function test_a_student_account_cannot_reach_staff_pages(): void
    {
        $studentUser = $this->userWithRole('student', $this->alpha);

        $this->actingAs($studentUser)
            ->get('/admin/students')
            ->assertForbidden();
    }

    private function userWithRole(string $role, Branch $branch): User
    {
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $user->assignRole($role);

        return $user;
    }
}
