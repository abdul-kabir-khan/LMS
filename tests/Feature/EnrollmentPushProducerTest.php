<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Jobs\ProcessOutboxJob;
use App\Modules\Learning\Models\LrnUserMapping;
use App\Modules\Learning\Services\LearningService;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Students\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The producer half of an enrolment push.
 *
 * `pushEnrollmentToMoodle` used to look its course up in `lrn_course_mappings`,
 * which has no table: every call failed before writing a row, so the outbox
 * never saw a push at all. The course is now the caller's argument, and these
 * tests prove a row is written and then delivered.
 */
final class EnrollmentPushProducerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_push_is_enqueued_with_the_course_the_caller_names(): void
    {
        $enrollment = $this->enrollment();

        $queued = (new LearningService)->pushEnrollmentToMoodle($enrollment->id, '31');

        $this->assertTrue($queued);

        $row = Outbox::query()->sole();

        $this->assertSame('enrollment_push', $row->entity_type);
        $this->assertSame($enrollment->id, $row->entity_id);
        $this->assertSame('push', $row->action);
        $this->assertSame('pending', $row->state);
        $this->assertSame('enrollment_push:'.$enrollment->id.':31', $row->idempotency_key);
        $this->assertSame($enrollment->id, $row->payload['enrollment_id']);
        $this->assertSame('31', $row->payload['moodle_course_id']);
        $this->assertSame('student', $row->payload['role']);
    }

    public function test_a_revocation_is_enqueued_with_the_course_to_unenrol_from(): void
    {
        $enrollment = $this->enrollment();

        $queued = (new LearningService)->revokeMoodleEnrollment($enrollment->id, '31');

        $this->assertTrue($queued);

        $row = Outbox::query()->sole();

        $this->assertSame('enrollment_revocation', $row->entity_type);
        $this->assertSame('31', $row->payload['moodle_course_id']);
    }

    public function test_a_call_with_no_numeric_course_id_is_refused_before_it_reaches_the_outbox(): void
    {
        $enrollment = $this->enrollment();

        foreach (['', '0', 'abc', '-3', '31a'] as $courseId) {
            $this->assertFalse(
                (new LearningService)->pushEnrollmentToMoodle($enrollment->id, $courseId),
                "A course id of [{$courseId}] must be refused, not queued as a dead row.",
            );
            $this->assertFalse((new LearningService)->revokeMoodleEnrollment($enrollment->id, $courseId));
        }

        $this->assertSame(0, Outbox::query()->count(), 'Nothing may be written for a course id Moodle cannot use.');
    }

    public function test_a_push_for_a_missing_enrollment_is_refused(): void
    {
        $this->assertFalse((new LearningService)->pushEnrollmentToMoodle(999_999, '31'));
        $this->assertFalse((new LearningService)->revokeMoodleEnrollment(999_999, '31'));

        $this->assertSame(0, Outbox::query()->count());
    }

    public function test_a_queued_push_is_delivered_end_to_end(): void
    {
        config([
            'moodle.base_url' => 'https://moodle.test',
            'moodle.token' => 'test-token',
            'moodle.roles.student' => 5,
        ]);
        Http::fake(['moodle.test/*' => Http::response([], 200)]);

        $enrollment = $this->enrollment();
        LrnUserMapping::recordForStudent((int) $enrollment->student_id, 4242, $enrollment->branch_id);

        $this->assertTrue((new LearningService)->pushEnrollmentToMoodle($enrollment->id, '31'));

        (new ProcessOutboxJob)->handle();

        $this->assertSame('succeeded', Outbox::query()->sole()->state);

        Http::assertSent(function (Request $request): bool {
            return $request['wsfunction'] === 'enrol_manual_enrol_users'
                && (int) ($request['enrolments'][0]['userid'] ?? 0) === 4242
                && (int) ($request['enrolments'][0]['courseid'] ?? 0) === 31;
        });

        $enrollment->refresh();

        $this->assertSame(4242, $enrollment->lms_user_id);
        $this->assertNotNull($enrollment->lms_synced_at);
    }

    private function enrollment(): Enrollment
    {
        $branch = Branch::factory()->create();
        $batch = Batch::factory()->create(['branch_id' => $branch->id]);
        $student = Student::factory()->create(['branch_id' => $branch->id]);

        return Enrollment::factory()->create([
            'branch_id' => $branch->id,
            'batch_id' => $batch->id,
            'student_id' => $student->id,
        ]);
    }
}
