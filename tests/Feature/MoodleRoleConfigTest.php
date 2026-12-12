<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Jobs\ProcessOutboxJob;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Students\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The shape of config/moodle.php itself (ADR-007 §4.2).
 *
 * The other handler tests inject `moodle.roles.student`, which is the same key
 * the handler reads, so they pass whatever the file says. The file said `0` and
 * `1`: every push looked up `roles.student`, found null and threw, so the tests
 * were green and nothing was ever delivered. These read the real file.
 */
final class MoodleRoleConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_real_config_file_names_the_roles_the_push_handler_reads(): void
    {
        $roles = $this->rolesFromFile();

        $this->assertSame(
            ['teacher', 'student'],
            array_keys($roles),
            'the keys are the role names a payload names, not list indexes',
        );

        foreach ($roles as $name => $id) {
            // The handler refuses anything that is not a positive int, and a
            // value straight from `env()` would be a numeric string.
            $this->assertTrue(is_int($id), "moodle.roles.{$name} is an int");
        }
    }

    public function test_a_push_delivers_the_role_id_the_real_config_file_defines(): void
    {
        Http::fake(['moodle.test/*' => Http::response([], 200)]);

        // The real keys, with the ids filled the way production fills them.
        config([
            'moodle.base_url' => 'https://moodle.test',
            'moodle.token' => 'test-token',
            'moodle.roles' => array_map(fn (): int => 5, $this->rolesFromFile()),
        ]);

        $branch = Branch::factory()->create();

        $enrollment = Enrollment::factory()->create([
            'branch_id' => $branch->id,
            'batch_id' => Batch::factory()->create(['branch_id' => $branch->id])->id,
            'student_id' => Student::factory()->create(['branch_id' => $branch->id])->id,
            'lms_user_id' => 4242,
        ]);

        $row = Outbox::create([
            'entity_type' => 'enrollment_push',
            'entity_id' => $enrollment->id,
            'branch_id' => $branch->id,
            'action' => 'push',
            'payload' => [
                'enrollment_id' => $enrollment->id,
                'moodle_course_id' => '31',
                'role' => 'student',
            ],
            'state' => 'pending',
            'retry_count' => 0,
            'idempotency_key' => 'role-config:'.$enrollment->id,
        ]);

        (new ProcessOutboxJob)->handle();

        $this->assertSame(
            'succeeded',
            $row->fresh()?->state,
            "the file's keys reach the role the handler reads, so the row is delivered",
        );

        Http::assertSent(fn (Request $request): bool => (int) ($request['enrolments'][0]['roleid'] ?? 0) === 5);
    }

    /**
     * config/moodle.php as it is on disk, not as this suite has overridden it.
     *
     * `require` (not `require_once`) so each test reads the file again.
     *
     * @return array<string, int>
     */
    private function rolesFromFile(): array
    {
        /** @var array{roles: array<string, int>} $file */
        $file = require config_path('moodle.php');

        return $file['roles'];
    }
}
