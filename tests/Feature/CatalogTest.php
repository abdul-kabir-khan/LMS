<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Program;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class CatalogTest extends TestCase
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

    public function test_program_codes_are_unique(): void
    {
        Program::factory()->create(['code' => 'IT']);

        $this->expectException(QueryException::class);

        Program::factory()->create(['code' => 'IT']);
    }

    public function test_course_codes_are_unique_within_a_branch_but_shared_across_branches(): void
    {
        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();

        Course::factory()->create(['branch_id' => $alpha->id, 'code' => 'DIT-101']);
        Course::factory()->create(['branch_id' => $beta->id, 'code' => 'DIT-101']);

        $this->assertSame(
            2,
            Course::withoutBranchScope(fn (): int => Course::query()->where('code', 'DIT-101')->count()),
            'Two campuses may run the same course code independently.',
        );

        $this->expectException(ValidationException::class);

        Course::factory()->create(['branch_id' => $alpha->id, 'code' => 'DIT-101']);
    }

    public function test_courses_are_limited_to_the_active_branch(): void
    {
        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();

        $own = Course::factory()->create(['branch_id' => $alpha->id]);
        Course::factory()->create(['branch_id' => $beta->id]);

        app(BranchContext::class)->set($alpha->id);

        $this->assertSame([$own->id], Course::query()->pluck('id')->all());
    }

    public function test_a_course_created_in_context_takes_its_branch(): void
    {
        $branch = Branch::factory()->create();

        app(BranchContext::class)->set($branch->id);

        $course = Course::factory()->create(['branch_id' => null]);

        $this->assertSame($branch->id, $course->refresh()->branch_id);
    }

    public function test_the_catalog_price_is_exposed_as_money(): void
    {
        $course = Course::factory()->create(['fee_total_paisa' => 4_500_000]);

        $this->assertSame(4_500_000, $course->feeTotal()->toPaisa());
        $this->assertSame('45000.00', $course->feeTotal()->toDecimalString());
    }

    public function test_a_branch_admin_cannot_manage_another_branch_course(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();

        $admin = User::factory()->create(['branch_id' => $alpha->id]);
        $admin->assignRole('branch_admin');

        $own = Course::factory()->create(['branch_id' => $alpha->id]);
        $foreign = Course::factory()->create(['branch_id' => $beta->id]);

        $this->assertTrue(Gate::forUser($admin)->allows('update', $own));
        $this->assertFalse(Gate::forUser($admin)->allows('update', $foreign));
        $this->assertFalse(Gate::forUser($admin)->allows('delete', $foreign));
    }

    public function test_a_role_without_the_catalog_permission_cannot_manage_programs(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $instructor = User::factory()->create();
        $instructor->assignRole('instructor');

        $program = Program::factory()->create();

        $this->assertFalse(Gate::forUser($instructor)->allows('viewAny', Program::class));
        $this->assertFalse(Gate::forUser($instructor)->allows('update', $program));
    }

    public function test_a_super_admin_bypasses_the_branch_check(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $foreign = Course::factory()->create(['branch_id' => Branch::factory()->create()->id]);

        $this->assertTrue(Gate::forUser($superAdmin)->allows('update', $foreign));
    }
}
