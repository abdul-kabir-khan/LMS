<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Learning\Jobs\ProcessOutboxJob;
use App\Modules\Learning\Models\LrnCourseMapping;
use App\Modules\Learning\Models\LrnUserMapping;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The roster drives Moodle.
 *
 * Enrolling queues a push; leaving the roster queues a revocation. Both go
 * through the outbox (ADR-008), so a staff action never waits on Moodle, and a
 * course that is not mapped yet queues nothing at all.
 */
final class EnrollmentMoodleSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_enrolling_a_mapped_course_queues_a_push(): void
    {
        $batch = $this->batch();
        $this->map($this->feeFor($batch), '31', $batch->branch_id);

        $student = $this->student($batch->branch_id);
        $enrollment = app(EnrollmentService::class)->enroll($student, $batch);

        $row = Outbox::query()->where('entity_type', 'enrollment_push')->sole();

        $this->assertSame($enrollment->id, $row->entity_id);
        $this->assertSame('push', $row->action);
        $this->assertSame('31', $row->payload['moodle_course_id']);
        $this->assertSame('student', $row->payload['role']);

        // The account has to exist before the push can name a userid for it.
        $this->assertSame(1, Outbox::query()->where('entity_type', 'user_mapping')->count());
    }

    public function test_enrolling_a_course_without_a_mapping_queues_nothing(): void
    {
        $batch = $this->batch();

        app(EnrollmentService::class)->enroll($this->student($batch->branch_id), $batch);

        $this->assertSame(0, Outbox::query()->count(), 'There is no Moodle course to push to yet.');
    }

    public function test_withdrawing_an_enrolment_queues_a_revocation(): void
    {
        $batch = $this->batch();
        $this->map($this->feeFor($batch), '31', $batch->branch_id);

        $enrollment = app(EnrollmentService::class)->enroll($this->student($batch->branch_id), $batch);

        // The panel writes the status directly, so the observer is the only
        // place a withdrawal passes through.
        $enrollment->update(['status' => EnrollmentStatus::Withdrawn]);

        $revocation = Outbox::query()->where('entity_type', 'enrollment_revocation')->sole();

        $this->assertSame($enrollment->id, $revocation->entity_id);
        $this->assertSame('revoke', $revocation->action);
        $this->assertSame('31', $revocation->payload['moodle_course_id']);
    }

    public function test_cancelling_an_enrolment_queues_a_revocation_too(): void
    {
        $batch = $this->batch();
        $this->map($this->feeFor($batch), '31', $batch->branch_id);

        $enrollment = app(EnrollmentService::class)->enroll($this->student($batch->branch_id), $batch);
        $enrollment->update(['status' => EnrollmentStatus::Cancelled]);

        $this->assertSame(1, Outbox::query()->where('entity_type', 'enrollment_revocation')->count());
    }

    public function test_completing_an_enrolment_keeps_its_moodle_access(): void
    {
        $batch = $this->batch();
        $this->map($this->feeFor($batch), '31', $batch->branch_id);

        $enrollment = app(EnrollmentService::class)->enroll($this->student($batch->branch_id), $batch);
        $enrollment->update(['status' => EnrollmentStatus::Completed]);

        $this->assertSame(0, Outbox::query()->where('entity_type', 'enrollment_revocation')->count());
    }

    public function test_a_withdrawn_student_queues_a_revocation_for_their_active_enrolments(): void
    {
        $batch = $this->batch();
        $this->map($this->feeFor($batch), '31', $batch->branch_id);

        $student = $this->student($batch->branch_id);
        $enrollment = app(EnrollmentService::class)->enroll($student, $batch);

        $student->update(['status' => StudentStatus::Withdrawn]);

        $revocation = Outbox::query()->where('entity_type', 'enrollment_revocation')->sole();

        $this->assertSame($enrollment->id, $revocation->entity_id);
        $this->assertSame('31', $revocation->payload['moodle_course_id']);
    }

    public function test_a_queued_push_is_delivered_for_the_enrolled_student(): void
    {
        config([
            'moodle.base_url' => 'https://moodle.test',
            'moodle.token' => 'test-token',
            'moodle.roles.student' => 5,
        ]);
        Http::fake(['moodle.test/*' => Http::response([], 200)]);

        $batch = $this->batch();
        $this->map($this->feeFor($batch), '31', $batch->branch_id);

        $student = $this->student($batch->branch_id);
        LrnUserMapping::recordForStudent((int) $student->id, 4242, $batch->branch_id);

        $enrollment = app(EnrollmentService::class)->enroll($student, $batch);

        (new ProcessOutboxJob)->handle();

        $this->assertSame('succeeded', Outbox::query()->sole()->state);

        Http::assertSent(function (Request $request): bool {
            return $request['wsfunction'] === 'enrol_manual_enrol_users'
                && (int) ($request['enrolments'][0]['userid'] ?? 0) === 4242
                && (int) ($request['enrolments'][0]['courseid'] ?? 0) === 31;
        });

        $this->assertSame(4242, $enrollment->refresh()->lms_user_id);
    }

    public function test_queued_push_does_not_restore_a_withdrawn_student_and_reactivation_queues_access(): void
    {
        config(['moodle.roles.student' => 5, 'moodle.base_url' => 'https://moodle.test', 'moodle.token' => 'test-token']);
        Http::fake(['moodle.test/*' => Http::response('null', 200)]);
        $batch = $this->batch();
        $this->map($this->feeFor($batch), '31', $batch->branch_id);
        $student = $this->student($batch->branch_id);
        LrnUserMapping::recordForStudent($student->id, 4242, $batch->branch_id)->markSynced();
        $entry = app(EnrollmentService::class)->enroll($student, $batch);
        $entry->update(['status' => EnrollmentStatus::Withdrawn]);
        (new ProcessOutboxJob)->handle();
        Http::assertNotSent(fn (Request $request) => $request['wsfunction'] === 'enrol_manual_enrol_users');
        $this->assertTrue($entry->refresh()->learning_suspended);
        $entry->update(['status' => EnrollmentStatus::Active]);
        (new ProcessOutboxJob)->handle();
        $this->assertSame(31, $entry->refresh()->learning_course_id);
        $this->assertFalse($entry->learning_suspended);
    }

    private function batch(): Batch
    {
        $branch = Branch::factory()->create();
        $course = Course::factory()->create(['branch_id' => $branch->id]);

        return Batch::factory()->create([
            'branch_id' => $branch->id,
            'course_id' => $course->id,
        ]);
    }

    private function feeFor(Batch $batch): FeeStructure
    {
        return FeeStructure::factory()->create(['course_id' => $batch->course_id]);
    }

    private function map(FeeStructure $fee, string $moodleCourseId, int $branchId): LrnCourseMapping
    {
        return LrnCourseMapping::create([
            'branch_id' => $branchId,
            'ims_fee_structure_id' => $fee->id,
            'moodle_course_id' => $moodleCourseId,
            'sync_status' => 'succeeded',
        ]);
    }

    private function student(int $branchId): Student
    {
        return Student::factory()->create(['branch_id' => $branchId]);
    }
}
