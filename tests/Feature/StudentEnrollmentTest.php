<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class StudentEnrollmentTest extends TestCase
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

    public function test_student_numbers_are_allocated_sequentially_per_branch(): void
    {
        $branch = Branch::factory()->create();
        $other = Branch::factory()->create();

        $first = Student::factory()->create(['branch_id' => $branch->id, 'student_no' => null]);
        $second = Student::factory()->create(['branch_id' => $branch->id, 'student_no' => null]);
        $elsewhere = Student::factory()->create(['branch_id' => $other->id, 'student_no' => null]);

        $this->assertSame($this->studentNo(1), $first->student_no);
        $this->assertSame($this->studentNo(2), $second->student_no);
        $this->assertSame($this->studentNo(1), $elsewhere->student_no, 'Each branch has its own sequence.');
    }

    public function test_a_duplicate_student_number_is_a_validation_error(): void
    {
        $branch = Branch::factory()->create();

        Student::factory()->create(['branch_id' => $branch->id, 'student_no' => 'STU-0001']);

        try {
            Student::factory()->create(['branch_id' => $branch->id, 'student_no' => 'STU-0001']);
            $this->fail('A duplicate student number must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('student_no', $exception->errors());
        }
    }

    public function test_students_are_scoped_to_the_active_branch(): void
    {
        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();

        $own = Student::factory()->create(['branch_id' => $alpha->id]);
        Student::factory()->create(['branch_id' => $beta->id]);

        app(BranchContext::class)->set($alpha->id);

        $this->assertSame([$own->id], Student::query()->pluck('id')->all());
    }

    public function test_status_changes_follow_the_lifecycle(): void
    {
        $student = Student::factory()->create();

        $student->transitionTo(StudentStatus::OnHold);
        $this->assertSame(StudentStatus::OnHold, $student->refresh()->status);

        $student->transitionTo(StudentStatus::Active);
        $this->assertSame(StudentStatus::Active, $student->refresh()->status);

        $student->transitionTo(StudentStatus::Withdrawn);

        // Reinstatement keeps the record: its enrolments, invoices and history
        // still belong to it.
        $student->transitionTo(StudentStatus::Active);
        $this->assertSame(StudentStatus::Active, $student->refresh()->status);

        $student->transitionTo(StudentStatus::Graduated);

        // Graduating is final; a returning graduate is a new record.
        $this->expectException(ValidationException::class);
        $student->transitionTo(StudentStatus::Active);
    }

    public function test_enrolling_a_student_takes_a_seat(): void
    {
        $branch = Branch::factory()->create();
        $batch = $this->batch($branch, capacity: 5);
        $student = Student::factory()->create(['branch_id' => $branch->id]);

        $enrollment = app(EnrollmentService::class)->enroll($student, $batch);

        $this->assertSame('active', $enrollment->status->value);
        $this->assertSame($batch->id, $enrollment->batch_id);
        $this->assertSame(4, $batch->remainingSeats());
    }

    public function test_the_last_seat_cannot_be_oversold(): void
    {
        $branch = Branch::factory()->create();
        $batch = $this->batch($branch, capacity: 1);
        $service = app(EnrollmentService::class);

        $service->enroll(Student::factory()->create(['branch_id' => $branch->id]), $batch);

        $this->expectException(ValidationException::class);

        $service->enroll(Student::factory()->create(['branch_id' => $branch->id]), $batch);
    }

    public function test_an_enrollment_locks_the_price_in_force_on_that_day(): void
    {
        $branch = Branch::factory()->create();
        $batch = $this->batch($branch, capacity: 5);
        $student = Student::factory()->create(['branch_id' => $branch->id]);

        $first = FeeStructure::factory()->create([
            'course_id' => $batch->course_id,
            'version' => 1,
            'total_paisa' => 4_000_000,
            'effective_from' => '2026-01-01',
        ]);

        $enrollment = app(EnrollmentService::class)->enroll($student, $batch, Carbon::parse('2026-06-01'));

        // A price raised later is a new version, not a rewrite of this one.
        FeeStructure::factory()->create([
            'course_id' => $batch->course_id,
            'version' => 2,
            'total_paisa' => 6_000_000,
            'effective_from' => '2026-07-01',
        ]);

        $enrollment->refresh();

        $this->assertSame($first->id, $enrollment->fee_structure_id);
        $this->assertSame(4_000_000, $enrollment->fee_paisa);
    }

    public function test_a_student_cannot_be_enrolled_in_the_same_batch_twice(): void
    {
        $branch = Branch::factory()->create();
        $batch = $this->batch($branch);
        $student = Student::factory()->create(['branch_id' => $branch->id]);
        $service = app(EnrollmentService::class);

        $service->enroll($student, $batch);

        try {
            $service->enroll($student, $batch);
            $this->fail('A duplicate enrollment must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('student_id', $exception->errors());
        }

        $this->assertSame(1, Enrollment::query()->where('batch_id', $batch->id)->count());
    }

    public function test_a_student_from_another_branch_cannot_enroll(): void
    {
        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();

        $batch = $this->batch($alpha);
        $foreign = Student::factory()->create(['branch_id' => $beta->id]);

        $this->expectException(ValidationException::class);

        app(EnrollmentService::class)->enroll($foreign, $batch);
    }

    public function test_a_withdrawn_student_cannot_enroll(): void
    {
        $branch = Branch::factory()->create();
        $batch = $this->batch($branch);
        $student = Student::factory()->withdrawn()->create(['branch_id' => $branch->id]);

        $this->expectException(ValidationException::class);

        app(EnrollmentService::class)->enroll($student, $batch);
    }

    /** The format is configuration, not a constant in the test. */
    private function studentNo(int $sequence): string
    {
        return sprintf(
            '%s-%d-%s',
            (string) config('institute.student_number_prefix'),
            (int) now()->format('Y'),
            str_pad((string) $sequence, (int) config('institute.student_number_padding'), '0', STR_PAD_LEFT),
        );
    }

    private function batch(Branch $branch, int $capacity = 20): Batch
    {
        $course = Course::factory()->create(['branch_id' => $branch->id]);

        return Batch::factory()->create([
            'branch_id' => $branch->id,
            'course_id' => $course->id,
            'capacity' => $capacity,
        ]);
    }
}
