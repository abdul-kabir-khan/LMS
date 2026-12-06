<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Jobs\ProcessOutboxJob;
use App\Modules\Learning\Models\LrnUserMapping;
use App\Modules\Learning\Services\UserProvisioningService;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Models\User;
use App\Modules\Students\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Provisioning is where a Moodle user id becomes known, and the mapping table is
 * where it is kept (API_AND_INTEGRATION.md §3.3). Before this, provisioning wrote
 * the IMS *user* id into the student reference — the table did not even exist —
 * so an enrolment push could never find a `userid` to send.
 */
final class MoodleUserProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_provisioning_records_the_moodle_user_against_the_student(): void
    {
        $branch = Branch::factory()->create();
        $user = User::factory()->create(['email' => 'sana@example.test']);
        $student = Student::factory()->create([
            'branch_id' => $branch->id,
            'user_id' => $user->id,
            'email' => 'sana@example.test',
        ]);

        $mapping = (new UserProvisioningService)->provisionFromMoodle([
            'id' => 4242,
            'email' => 'sana@example.test',
            'firstname' => 'Sana',
            'lastname' => 'Khan',
        ]);

        $this->assertSame(4242, $mapping->moodle_user_id);
        $this->assertSame($student->id, $mapping->ims_student_id, 'The mapping is keyed by the IMS student.');
        $this->assertSame($branch->id, $mapping->branch_id);

        $this->assertSame(
            4242,
            LrnUserMapping::byImsStudentId($student->id)?->moodle_user_id,
            'An enrolment push reads the Moodle user id back through the student.',
        );
    }

    public function test_provisioning_links_a_moodle_user_that_was_stored_without_a_student(): void
    {
        $mapping = LrnUserMapping::create([
            'moodle_user_id' => 4242,
            'ims_student_id' => null,
            'sync_status' => 'pending',
        ]);

        $user = User::factory()->create(['email' => 'sana@example.test']);
        $student = Student::factory()->create([
            'user_id' => $user->id,
            'email' => 'sana@example.test',
        ]);

        (new UserProvisioningService)->provisionFromMoodle([
            'id' => 4242,
            'email' => 'sana@example.test',
        ]);

        $mapping->refresh();

        $this->assertSame($student->id, $mapping->ims_student_id);
        $this->assertSame(
            1,
            LrnUserMapping::query()->count(),
            'Re-provisioning updates the existing row instead of adding a second one.',
        );
    }

    public function test_a_moodle_user_with_no_student_is_stored_unlinked(): void
    {
        // An id that belongs to no student must not be written into a column
        // that points at `students`.
        $mapping = (new UserProvisioningService)->provisionFromMoodle([
            'id' => 4242,
            'email' => 'nobody@example.test',
            'firstname' => 'No',
            'lastname' => 'Body',
        ]);

        $this->assertSame(4242, $mapping->moodle_user_id);
        $this->assertNull($mapping->ims_student_id);
    }

    public function test_an_enrolment_push_delivers_for_a_provisioned_student(): void
    {
        // The whole chain: provisioning learns the Moodle id, the producer queues
        // the push, the handler resolves the id through the mapping.
        config([
            'moodle.base_url' => 'https://moodle.test',
            'moodle.token' => 'test-token',
            'moodle.roles.student' => 5,
        ]);
        Http::fake(['moodle.test/*' => Http::response([], 200)]);

        $branch = Branch::factory()->create();
        $batch = Batch::factory()->create(['branch_id' => $branch->id]);
        $user = User::factory()->create(['email' => 'sana@example.test']);
        $student = Student::factory()->create([
            'branch_id' => $branch->id,
            'user_id' => $user->id,
            'email' => 'sana@example.test',
        ]);
        $enrollment = Enrollment::factory()->create([
            'branch_id' => $branch->id,
            'batch_id' => $batch->id,
            'student_id' => $student->id,
            'lms_user_id' => null,
        ]);

        (new UserProvisioningService)->provisionFromMoodle([
            'id' => 4242,
            'email' => 'sana@example.test',
        ]);

        $payload = [
            'enrollment_id' => $enrollment->id,
            'moodle_course_id' => '31',
            'role' => 'student',
        ];

        $row = Outbox::create([
            'entity_type' => 'enrollment_push',
            'entity_id' => $enrollment->id,
            'action' => 'push',
            'payload' => $payload,
            'state' => 'pending',
            'retry_count' => 0,
            'idempotency_key' => 'enrollment_push:'.$enrollment->id.':31',
        ]);

        (new ProcessOutboxJob)->handle();

        $this->assertSame('succeeded', $row->fresh()->state);

        Http::assertSent(function (Request $request): bool {
            return $request['wsfunction'] === 'enrol_manual_enrol_users'
                && (int) ($request['enrolments'][0]['userid'] ?? 0) === 4242
                && (int) ($request['enrolments'][0]['courseid'] ?? 0) === 31;
        });

        $this->assertSame(4242, $enrollment->refresh()->lms_user_id);
    }
}
