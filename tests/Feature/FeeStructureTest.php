<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

final class FeeStructureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(BranchContext::class)->clear();
    }

    public function test_versions_increment_per_course(): void
    {
        $course = Course::factory()->create();
        $other = Course::factory()->create();

        $this->assertSame(1, FeeStructure::nextVersionFor($course->id));

        FeeStructure::factory()->create(['course_id' => $course->id, 'version' => 1]);

        $this->assertSame(2, FeeStructure::nextVersionFor($course->id));
        $this->assertSame(1, FeeStructure::nextVersionFor($other->id), 'Versioning is per course.');
    }

    public function test_components_sum_to_the_declared_total(): void
    {
        $feeStructure = FeeStructure::factory()->create([
            'total_paisa' => 5_000_000,
            'components' => [
                ['name' => 'Tuition', 'amount_paisa' => 4_500_000],
                ['name' => 'Admission', 'amount_paisa' => 500_000],
            ],
        ]);

        $this->assertSame(5_000_000, $feeStructure->componentsTotal()->toPaisa());
        $this->assertSame('50000.00', $feeStructure->total()->toDecimalString());
    }

    public function test_a_version_cannot_be_reused_for_the_same_course(): void
    {
        $course = Course::factory()->create();

        FeeStructure::factory()->create(['course_id' => $course->id, 'version' => 1]);

        $this->expectException(QueryException::class);

        FeeStructure::factory()->create(['course_id' => $course->id, 'version' => 1]);
    }

    public function test_fee_structures_are_append_only(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $accountant = User::factory()->create();
        $accountant->assignRole('accountant');

        $feeStructure = FeeStructure::factory()->create();

        $this->assertTrue(Gate::forUser($accountant)->allows('create', FeeStructure::class));
        $this->assertFalse(Gate::forUser($accountant)->allows('update', $feeStructure));
        $this->assertFalse(Gate::forUser($accountant)->allows('delete', $feeStructure));
    }

    public function test_a_role_without_the_finance_permission_cannot_create_prices(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $instructor = User::factory()->create();
        $instructor->assignRole('instructor');

        $feeStructure = FeeStructure::factory()->create();

        $this->assertFalse(Gate::forUser($instructor)->allows('create', FeeStructure::class));
        $this->assertFalse(Gate::forUser($instructor)->allows('view', $feeStructure));
    }
}
