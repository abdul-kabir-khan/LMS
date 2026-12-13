<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Course;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PublicCatalogTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        app(BranchContext::class)->clear();

        $this->branch = Branch::factory()->create([
            'code' => (string) config('institute.default_branch_code'),
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_published_courses_are_listed(): void
    {
        $course = Course::factory()->published()->create([
            'branch_id' => $this->branch->id,
            'name' => 'Diploma in Information Technology',
            'slug' => 'dit-101',
        ]);

        $this->get(route('catalog.index'))
            ->assertOk()
            ->assertSee($course->name)
            ->assertSee(route('catalog.show', ['slug' => 'dit-101']));
    }

    public function test_an_unpublished_course_is_hidden_and_its_page_is_not_found(): void
    {
        $draft = Course::factory()->create([
            'branch_id' => $this->branch->id,
            'name' => 'Network Administration',
            'slug' => 'net-201',
            'is_published' => false,
        ]);

        $this->get(route('catalog.index'))
            ->assertOk()
            ->assertDontSee($draft->name);

        $this->get(route('catalog.show', ['slug' => 'net-201']))->assertNotFound();
    }

    public function test_another_branch_catalog_is_not_exposed(): void
    {
        $other = Branch::factory()->create(['is_active' => true]);

        $foreign = Course::factory()->published()->create([
            'branch_id' => $other->id,
            'name' => 'Accounting at Another Campus',
            'slug' => 'acc-101',
        ]);

        $this->get(route('catalog.index'))
            ->assertOk()
            ->assertDontSee($foreign->name);

        $this->get(route('catalog.show', ['slug' => 'acc-101']))->assertNotFound();
    }

    public function test_the_course_page_shows_the_fee_and_syllabus(): void
    {
        $course = Course::factory()->published()->create([
            'branch_id' => $this->branch->id,
            'name' => 'Web Development Fundamentals',
            'slug' => 'web-201',
            'syllabus' => 'Week 1: HTML and CSS',
            'fee_total_paisa' => 3_500_000,
        ]);

        $this->get(route('catalog.show', ['slug' => 'web-201']))
            ->assertOk()
            ->assertSee($course->name)
            ->assertSee('Rs 35,000.00')
            ->assertSee('Week 1: HTML and CSS')
            ->assertSee($this->branch->name);
    }

    public function test_the_catalog_filters_can_be_shared_as_a_url(): void
    {
        $course = Course::factory()->published()->create([
            'branch_id' => $this->branch->id, 'mode' => 'online', 'level' => 'beginner', 'duration_weeks' => 8,
        ]);
        $other = Course::factory()->published()->create([
            'branch_id' => $this->branch->id, 'mode' => 'physical', 'level' => 'beginner', 'duration_weeks' => 8,
            'program_id' => $course->program_id,
        ]);
        $this->get(route('catalog.index', ['mode' => 'online', 'weeks' => 8, 'program' => $course->program_id, 'level' => 'beginner']))
            ->assertOk()->assertSee($course->name)->assertDontSee($other->name);
    }

    public function test_an_unknown_slug_returns_not_found(): void
    {
        $this->get(route('catalog.show', ['slug' => 'does-not-exist']))->assertNotFound();
    }

    public function test_the_home_page_links_to_the_catalog(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('catalog.index'));
    }
}
