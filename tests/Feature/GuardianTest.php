<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\GuardianService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class GuardianTest extends TestCase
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

    public function test_the_first_linked_guardian_becomes_primary(): void
    {
        $student = Student::factory()->create();
        $guardian = Guardian::factory()->create(['branch_id' => $student->branch_id]);

        app(GuardianService::class)->link($student, $guardian);

        $this->assertSame([$guardian->id], $this->primaries($student));
    }

    public function test_a_new_primary_demotes_the_previous_one(): void
    {
        $student = Student::factory()->create();
        $service = app(GuardianService::class);

        $father = Guardian::factory()->create(['branch_id' => $student->branch_id]);
        $mother = Guardian::factory()->create(['branch_id' => $student->branch_id]);

        $service->link($student, $father, primary: true);
        $service->link($student, $mother);
        $service->setPrimary($student, $mother);

        $this->assertSame([$mother->id], $this->primaries($student), 'Exactly one guardian stays primary.');
    }

    public function test_unlinking_the_primary_promotes_the_remaining_guardian(): void
    {
        $student = Student::factory()->create();
        $service = app(GuardianService::class);

        $father = Guardian::factory()->create(['branch_id' => $student->branch_id]);
        $mother = Guardian::factory()->create(['branch_id' => $student->branch_id]);

        $service->link($student, $father, primary: true);
        $service->link($student, $mother);

        $service->unlink($student, $father);

        $this->assertSame([$mother->id], $this->primaries($student), 'A student keeps a primary guardian.');
        $this->assertSame(1, $student->guardians()->count());
    }

    public function test_linking_the_same_guardian_twice_keeps_one_link(): void
    {
        $student = Student::factory()->create();
        $guardian = Guardian::factory()->create(['branch_id' => $student->branch_id]);
        $service = app(GuardianService::class);

        $service->link($student, $guardian);
        $service->link($student, $guardian, primary: true);

        $this->assertSame(1, $student->guardians()->count());
        $this->assertSame([$guardian->id], $this->primaries($student));
    }

    public function test_a_guardian_from_another_branch_cannot_be_linked(): void
    {
        $student = Student::factory()->create();
        $foreign = Guardian::factory()->create(['branch_id' => Branch::factory()->create()->id]);

        $this->expectException(ValidationException::class);

        app(GuardianService::class)->link($student, $foreign);
    }

    public function test_creating_a_guardian_for_a_student_can_make_it_primary(): void
    {
        $student = Student::factory()->create();

        $guardian = app(GuardianService::class)->createFor(
            $student,
            ['name' => 'Mr. Khan', 'relationship' => 'father', 'phone' => '03001234567'],
            primary: true,
        );

        $this->assertSame($student->branch_id, $guardian->branch_id);
        $this->assertSame([$guardian->id], $this->primaries($student));
    }

    public function test_guardians_are_scoped_to_the_active_branch(): void
    {
        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();

        $own = Guardian::factory()->create(['branch_id' => $alpha->id]);
        Guardian::factory()->create(['branch_id' => $beta->id]);

        app(BranchContext::class)->set($alpha->id);

        $this->assertSame([$own->id], Guardian::query()->pluck('id')->all());
    }

    /** @return list<int> */
    private function primaries(Student $student): array
    {
        return $student->guardians()
            ->wherePivot('is_primary', true)
            ->pluck('guardians.id')
            ->all();
    }
}
