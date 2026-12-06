<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Jobs\ProcessOutboxJob;
use App\Modules\Learning\Models\LrnUserMapping;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Students\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The two entity types `LearningService` actually writes.
 *
 * Before these handlers existed, `enrollment_push` and `enrollment_revocation`
 * rows hit the default arm of the drain, threw, and spent their six attempts in
 * six minutes: every real integration row died without a single Moodle call.
 * These tests pin the delivery itself, and pin that a row which cannot be
 * delivered says so instead of being marked `succeeded`.
 */
final class OutboxEnrollmentHandlersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'moodle.base_url' => 'https://moodle.test',
            'moodle.token' => 'test-token',
            'moodle.roles.student' => 5,
        ]);
    }

    /** A Moodle that accepts whatever it is sent, and answers with an empty result. */
    private function fakeSuccessfulMoodle(): void
    {
        Http::fake(['moodle.test/*' => Http::response([], 200)]);
    }

    public function test_an_enrollment_push_enrols_the_student_in_the_mapped_course(): void
    {
        $this->fakeSuccessfulMoodle();

        $enrollment = $this->enrollment(moodleUserId: 4242);

        $row = $this->row('enrollment_push', 'push', [
            'enrollment_id' => $enrollment->id,
            'moodle_course_id' => '31',
            'role' => 'student',
        ]);

        (new ProcessOutboxJob)->handle();

        $row->refresh();

        $this->assertSame('succeeded', $row->state);
        $this->assertNull($row->dead_at);

        Http::assertSent(function (Request $request): bool {
            $enrolment = $request['enrolments'][0] ?? [];

            return str_ends_with($request->url(), '/webservice/rest/server.php')
                && $request['wsfunction'] === 'enrol_manual_enrol_users'
                && $request['wstoken'] === 'test-token'
                && $request['moodlewsrestformat'] === 'json'
                && (int) ($enrolment['userid'] ?? 0) === 4242
                && (int) ($enrolment['courseid'] ?? 0) === 31
                && (int) ($enrolment['roleid'] ?? 0) === 5
                && (int) ($enrolment['timeend'] ?? -1) === 0;
        });

        $this->assertNotNull(
            $enrollment->refresh()->lms_synced_at,
            'A delivered push records when the enrolment last synced.',
        );
    }

    public function test_a_push_resolves_the_moodle_user_from_the_student_mapping(): void
    {
        $this->fakeSuccessfulMoodle();

        // Provisioning knows the Moodle id; this enrolment has never been
        // delivered, so its own `lms_user_id` is still empty.
        $enrollment = $this->enrollment(moodleUserId: null);

        LrnUserMapping::recordForStudent((int) $enrollment->student_id, 4242, $enrollment->branch_id);

        $row = $this->row('enrollment_push', 'push', [
            'enrollment_id' => $enrollment->id,
            'moodle_course_id' => '31',
            'role' => 'student',
        ]);

        (new ProcessOutboxJob)->handle();

        $this->assertSame('succeeded', $row->fresh()->state);

        Http::assertSent(function (Request $request): bool {
            return $request['wsfunction'] === 'enrol_manual_enrol_users'
                && (int) ($request['enrolments'][0]['userid'] ?? 0) === 4242;
        });

        $this->assertSame(
            4242,
            $enrollment->refresh()->lms_user_id,
            'A delivered push records the Moodle user id it used on the enrolment.',
        );
    }

    public function test_an_enrollment_revocation_removes_the_moodle_enrolment(): void
    {
        $this->fakeSuccessfulMoodle();

        $enrollment = $this->enrollment(moodleUserId: 4242);

        $row = $this->row('enrollment_revocation', 'revoke', [
            'enrollment_id' => $enrollment->id,
            'moodle_course_id' => '31',
        ]);

        (new ProcessOutboxJob)->handle();

        $row->refresh();

        $this->assertSame('succeeded', $row->state);

        Http::assertSent(function (Request $request): bool {
            $enrolment = $request['enrolments'][0] ?? [];

            return $request['wsfunction'] === 'enrol_manual_unenrol_users'
                && (int) ($enrolment['userid'] ?? 0) === 4242
                && (int) ($enrolment['courseid'] ?? 0) === 31;
        });
    }

    public function test_a_moodle_error_payload_leaves_the_row_retrying(): void
    {
        // Moodle answers failures with HTTP 200 and an `exception` body (docs
        // §3.4); reading only the status would record a delivery that failed.
        Http::fake(['moodle.test/*' => Http::response([
            'exception' => 'moodle_exception',
            'errorcode' => 'invalidcourseid',
            'message' => 'Course does not exist',
        ], 200)]);

        $enrollment = $this->enrollment(moodleUserId: 4242);

        $row = $this->row('enrollment_push', 'push', [
            'enrollment_id' => $enrollment->id,
            'moodle_course_id' => '31',
        ]);

        (new ProcessOutboxJob)->handle();

        $row->refresh();

        $this->assertSame('retrying', $row->state);
        $this->assertSame(1, $row->retry_count);
        $this->assertNull(
            $enrollment->refresh()->lms_synced_at,
            'A failed call must not record a sync.',
        );
    }

    public function test_a_student_with_no_moodle_user_id_fails_without_calling_moodle(): void
    {
        $this->fakeSuccessfulMoodle();

        $enrollment = $this->enrollment(moodleUserId: null);

        $row = $this->row('enrollment_push', 'push', [
            'enrollment_id' => $enrollment->id,
            'moodle_course_id' => '31',
        ]);

        (new ProcessOutboxJob)->handle();

        $row->refresh();

        $this->assertSame('retrying', $row->state);
        $this->assertSame(1, $row->retry_count);
        Http::assertNothingSent();
    }

    public function test_a_row_missing_its_enrollment_fails_instead_of_succeeding(): void
    {
        $this->fakeSuccessfulMoodle();

        $row = $this->row('enrollment_revocation', 'revoke', [
            'enrollment_id' => 999_999,
            'moodle_course_id' => '31',
        ]);

        (new ProcessOutboxJob)->handle();

        $row->refresh();

        $this->assertSame('retrying', $row->state);
        $this->assertNull($row->dead_at);
        Http::assertNothingSent();
    }

    public function test_a_payload_written_as_json_text_before_the_cast_still_delivers(): void
    {
        // Rows already in the table hold JSON text; the payload cast decodes
        // them, so an in-flight row is not stranded by the upgrade.
        $this->fakeSuccessfulMoodle();

        $enrollment = $this->enrollment(moodleUserId: 4242);

        $id = DB::table('outbox')->insertGetId([
            'entity_type' => 'enrollment_push',
            'entity_id' => $enrollment->id,
            'action' => 'push',
            'payload' => json_encode([
                'enrollment_id' => $enrollment->id,
                'moodle_course_id' => '31',
                'role' => 'student',
            ], JSON_THROW_ON_ERROR),
            'state' => 'pending',
            'idempotency_key' => 'enrollment_push:'.$enrollment->id.':31',
            'retry_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        (new ProcessOutboxJob)->handle();

        $this->assertSame('succeeded', Outbox::query()->findOrFail($id)->state);
    }

    private function enrollment(?int $moodleUserId = 4242): Enrollment
    {
        $branch = Branch::factory()->create();
        $batch = Batch::factory()->create(['branch_id' => $branch->id]);
        $student = Student::factory()->create(['branch_id' => $branch->id]);

        return Enrollment::factory()->create([
            'branch_id' => $branch->id,
            'batch_id' => $batch->id,
            'student_id' => $student->id,
            'lms_user_id' => $moodleUserId,
        ]);
    }

    /** @param array<string, mixed> $payload */
    private function row(string $entityType, string $action, array $payload): Outbox
    {
        return Outbox::create([
            'entity_type' => $entityType,
            'entity_id' => (int) ($payload['enrollment_id'] ?? 0),
            'action' => $action,
            'payload' => $payload,
            'state' => 'pending',
            'retry_count' => 0,
            'idempotency_key' => $entityType.':'.($payload['enrollment_id'] ?? 0),
        ]);
    }
}
