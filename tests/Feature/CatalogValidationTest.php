<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Rules\CourseInBranch;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class CatalogValidationTest extends TestCase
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

    public function test_a_duplicate_code_is_a_validation_error_not_a_database_error(): void
    {
        $branch = Branch::factory()->create();

        Course::factory()->create(['branch_id' => $branch->id, 'code' => 'DIT-101']);

        try {
            Course::factory()->create(['branch_id' => $branch->id, 'code' => 'DIT-101']);
            $this->fail('A duplicate course code must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('code', $e->errors());
        }
    }

    public function test_a_duplicate_slug_is_a_validation_error(): void
    {
        $branch = Branch::factory()->create();

        Course::factory()->create(['branch_id' => $branch->id, 'slug' => 'dit-101']);

        try {
            Course::factory()->create(['branch_id' => $branch->id, 'slug' => 'dit-101']);
            $this->fail('A duplicate course slug must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('slug', $e->errors());
        }
    }

    public function test_the_same_code_and_slug_may_exist_in_another_branch(): void
    {
        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();

        Course::factory()->create(['branch_id' => $alpha->id, 'code' => 'DIT-101', 'slug' => 'dit-101']);
        Course::factory()->create(['branch_id' => $beta->id, 'code' => 'DIT-101', 'slug' => 'dit-101']);

        $this->assertSame(
            2,
            Course::withoutBranchScope(fn (): int => Course::query()->where('code', 'DIT-101')->count()),
        );
    }

    public function test_updating_a_course_without_changing_its_code_is_allowed(): void
    {
        $course = Course::factory()->create(['code' => 'WEB-201', 'slug' => 'web-201']);

        $course->update(['name' => 'Web Development (revised)']);

        $this->assertSame('Web Development (revised)', $course->refresh()->name);
    }

    public function test_a_fee_structure_cannot_price_a_course_from_another_branch(): void
    {
        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();

        $foreign = Course::factory()->create(['branch_id' => $beta->id]);
        $own = Course::factory()->create(['branch_id' => $alpha->id]);

        $rule = new CourseInBranch($alpha->id);

        $foreignFailed = false;
        $rule->validate('course_id', $foreign->id, function () use (&$foreignFailed): void {
            $foreignFailed = true;
        });

        $ownFailed = false;
        $rule->validate('course_id', $own->id, function () use (&$ownFailed): void {
            $ownFailed = true;
        });

        $this->assertTrue($foreignFailed, 'Another branch\'s course must be rejected.');
        $this->assertFalse($ownFailed, 'A course in the actor\'s branch must pass.');
    }

    public function test_the_rule_is_inert_without_a_branch_context(): void
    {
        $course = Course::factory()->create();

        $failed = false;
        (new CourseInBranch(null))->validate('course_id', $course->id, function () use (&$failed): void {
            $failed = true;
        });

        $this->assertFalse($failed, 'A super admin without context is not blocked by the branch rule.');
    }
}
