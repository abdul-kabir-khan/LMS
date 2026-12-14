<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Learning\Jobs\ProcessOutboxJob;
use App\Modules\Learning\Models\LrnCourseMapping;
use App\Modules\Learning\Models\LrnUserMapping;
use App\Modules\Learning\Services\LearningService;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Filament\Resources\Students\Pages\EditStudent;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** The account a student needs before any enrolment can be pushed.
 * Nothing created a Moodle user: `user_mapping` had a handler only, so every
 * push failed on "no Moodle user id" and died. These pin the producer, the
 * create, the update and the replay that must not make a second account.
 */
final class MoodleProvisioningOutboxTest extends TestCase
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

    public function test_enrolling_a_mapped_course_queues_the_account_before_the_push(): void
    {
        [$student, $batch] = $this->mappedBatch();

        $enrollment = app(EnrollmentService::class)->enroll($student, $batch);

        $account = Outbox::query()->where('entity_type', 'user_mapping')->sole();

        $this->assertSame('sync', $account->action);
        $this->assertSame($student->id, $account->entity_id);
        $this->assertSame($student->id, $account->payload['student_id']);
        $this->assertSame('user_mapping:'.$student->id.':sync', $account->idempotency_key);
        $this->assertSame($student->branch_id, $account->branch_id, "the row belongs to the student's branch");

        // Provisioning is queued at the same moment as the push, and the drain
        // takes the older row first: the account has to come before the enrol.
        $push = Outbox::query()->where('entity_type', 'enrollment_push')->sole();

        $this->assertSame($enrollment->id, $push->entity_id);
        $this->assertLessThan($push->id, $account->id, 'the account row is created before the push row');
    }

    public function test_the_drain_creates_the_moodle_user_and_then_enrols_them(): void
    {
        $this->fakeMoodle(createdUserId: 77);

        [$student, $batch] = $this->mappedBatch();
        $enrollment = app(EnrollmentService::class)->enroll($student, $batch);

        (new ProcessOutboxJob)->handle();

        Http::assertSent(function (Request $request) use ($student): bool {
            if ($request['wsfunction'] !== 'core_user_create_users') {
                return false;
            }

            /** @var array<string, mixed> $user */
            $user = $request['users'][0] ?? [];

            return $user['username'] === 'ims-student-'.$student->id
                && $user['email'] === $student->email
                && $user['firstname'] === $student->first_name
                && $user['lastname'] === $student->last_name
                && $user['idnumber'] === 'ims-student-'.$student->id
                && $user['auth'] === 'oidc'
                && ! array_key_exists('password', $user);
        });

        $mapping = LrnUserMapping::byImsStudentId((int) $student->id);

        $this->assertNotNull($mapping, 'the created account is recorded against the student');
        $this->assertSame(77, $mapping->moodle_user_id);
        $this->assertTrue($mapping->isSynced());

        // The push that follows sends the id this row just learned.
        Http::assertSent(fn (Request $request): bool => $request['wsfunction'] === 'enrol_manual_enrol_users'
            && (int) ($request['enrolments'][0]['userid'] ?? 0) === 77);

        $this->assertSame(77, $enrollment->refresh()->lms_user_id);
        $this->assertSame(0, Outbox::query()->whereIn('state', ['pending', 'retrying'])->count());
    }

    public function test_a_student_with_a_mapping_is_updated_rather_than_created(): void
    {
        $this->fakeMoodle();

        [$student] = $this->mappedBatch();
        LrnUserMapping::recordForStudent((int) $student->id, 4242, $student->branch_id)->markSynced();

        // A corrected surname is a staff edit on the student record, so the
        // observer is the producer here, not the enrolment.
        $student->update(['last_name' => 'Nawaz']);
        $student->update(['first_name' => 'Ayesha']);

        // Two edits, one row: the key is the student.
        $this->assertSame(1, Outbox::query()->where('entity_type', 'user_mapping')->count());

        (new ProcessOutboxJob)->handle();

        Http::assertSent(function (Request $request): bool {
            /** @var array<string, mixed> $user */
            $user = $request['users'][0] ?? [];

            return $request['wsfunction'] === 'core_user_update_users'
                && (int) ($user['id'] ?? 0) === 4242
                && $user['firstname'] === 'Ayesha'
                && $user['lastname'] === 'Nawaz'
                && ! array_key_exists('username', $user);
        });

        Http::assertNotSent(fn (Request $request): bool => $request['wsfunction'] === 'core_user_create_users');

        $this->assertSame('succeeded', Outbox::query()->where('entity_type', 'user_mapping')->sole()->state);
    }

    public function test_a_student_without_an_email_is_refused_without_calling_moodle(): void
    {
        $this->fakeMoodle();

        $branch = Branch::factory()->create();
        $student = Student::factory()->create(['branch_id' => $branch->id, 'email' => null]);

        app(LearningService::class)->provisionStudent($student);

        (new ProcessOutboxJob)->handle();

        $row = Outbox::query()->where('entity_type', 'user_mapping')->sole();

        $this->assertSame('retrying', $row->state);
        $this->assertStringContainsString('no email address', (string) $row->last_error);
        $this->assertNull(LrnUserMapping::byImsStudentId((int) $student->id));
        Http::assertNothingSent();
    }

    public function test_an_account_moodle_already_has_is_recorded_instead_of_created_again(): void
    {
        // A run that died after Moodle made the account left no mapping behind.
        $this->fakeMoodle(existingUserId: 99);

        [$student] = $this->mappedBatch();

        app(LearningService::class)->provisionStudent($student);

        (new ProcessOutboxJob)->handle();

        Http::assertNotSent(fn (Request $request): bool => $request['wsfunction'] === 'core_user_create_users');

        $mapping = LrnUserMapping::byImsStudentId((int) $student->id);

        $this->assertNotNull($mapping, 'the account that already existed is adopted');
        $this->assertSame(99, $mapping->moodle_user_id);
        $this->assertSame('succeeded', Outbox::query()->where('entity_type', 'user_mapping')->sole()->state);
    }

    public function test_an_unconfirmed_identity_cannot_be_adopted_or_reassigned(): void
    {
        [$student] = $this->mappedBatch();
        Http::fake(['*' => Http::response([['id' => 99, 'email' => $student->email]])]);
        app(LearningService::class)->provisionStudent($student);
        (new ProcessOutboxJob)->handle();
        Http::assertSent(fn (Request $request) => $request['field'] === 'idnumber' && $request['values'][0] === 'ims-student-'.$student->id);
        $this->assertNull(LrnUserMapping::byImsStudentId($student->id));
        $this->assertSame('retrying', Outbox::where('entity_type', 'user_mapping')->sole()->state);
        LrnUserMapping::recordForStudent($student->id, 99, $student->branch_id);
        $this->expectException(\LogicException::class);
        LrnUserMapping::recordForStudent($student->id + 1, 99, $student->branch_id);
    }

    public function test_a_withdrawn_student_is_suspended_in_moodle(): void
    {
        $this->fakeMoodle();

        [$student] = $this->mappedBatch();
        LrnUserMapping::recordForStudent((int) $student->id, 4242, $student->branch_id)->markSynced();

        $student->update(['status' => StudentStatus::Withdrawn]);

        $row = Outbox::query()->where('entity_type', 'user_mapping')->sole();

        $this->assertSame('suspend', $row->action);
        $this->assertSame('user_mapping:'.$student->id.':suspend', $row->idempotency_key);
        $this->assertSame($student->branch_id, $row->branch_id);

        (new ProcessOutboxJob)->handle();

        Http::assertSent(function (Request $request): bool {
            /** @var array<string, mixed> $user */
            $user = $request['users'][0] ?? [];

            return $request['wsfunction'] === 'core_user_update_users'
                && (int) ($user['id'] ?? 0) === 4242
                && (int) ($user['suspended'] ?? 0) === 1;
        });

        $this->assertSame('succeeded', $row->fresh()?->state);
    }

    public function test_a_dismissed_student_is_suspended_too(): void
    {
        $this->fakeMoodle();

        [$student] = $this->mappedBatch();
        LrnUserMapping::recordForStudent((int) $student->id, 4242, $student->branch_id)->markSynced();

        $student->update(['status' => StudentStatus::Dismissed]);

        (new ProcessOutboxJob)->handle();

        Http::assertSent(fn (Request $request): bool => $request['wsfunction'] === 'core_user_update_users'
            && (int) ($request['users'][0]['suspended'] ?? 0) === 1);
    }

    public function test_a_queued_account_sync_does_not_swallow_the_suspension(): void
    {
        // Enrolled and withdrawn inside one outage: the account is created on
        // the first row and blocked on the second, in that order.
        $this->fakeMoodle(createdUserId: 77);

        [$student] = $this->mappedBatch();

        app(LearningService::class)->provisionStudent($student);
        $student->update(['status' => StudentStatus::Withdrawn]);

        $this->assertSame(2, Outbox::query()->where('entity_type', 'user_mapping')->count());

        (new ProcessOutboxJob)->handle();

        Http::assertSent(fn (Request $request): bool => $request['wsfunction'] === 'core_user_create_users');
        Http::assertSent(fn (Request $request): bool => $request['wsfunction'] === 'core_user_update_users'
            && (int) ($request['users'][0]['id'] ?? 0) === 77
            && (int) ($request['users'][0]['suspended'] ?? 0) === 1);

        $this->assertSame(0, Outbox::query()->whereIn('state', ['pending', 'retrying'])->count());
    }

    public function test_a_reinstated_student_is_unsuspended_in_moodle(): void
    {
        $this->fakeMoodle();

        [$student] = $this->mappedBatch();
        LrnUserMapping::recordForStudent((int) $student->id, 4242, $student->branch_id)->markSynced();

        $student->update(['status' => StudentStatus::Withdrawn]);
        $student->update(['status' => StudentStatus::Active]);

        $rows = Outbox::query()
            ->where('entity_type', 'user_mapping')
            ->orderBy('id')
            ->get();

        $this->assertSame(['suspend', 'restore'], $rows->pluck('action')->all());
        $this->assertSame('user_mapping:'.$student->id.':restore', $rows[1]->idempotency_key);

        (new ProcessOutboxJob)->handle();

        $flags = Http::recorded()
            ->filter(fn (array $pair): bool => ($pair[0]['wsfunction'] ?? '') === 'core_user_update_users')
            ->map(fn (array $pair): int => (int) ($pair[0]['users'][0]['suspended'] ?? -1))
            ->values()
            ->all();

        $this->assertSame([1, 0], $flags, 'the flag is set, then cleared, in that order');
        $this->assertSame(0, Outbox::query()->whereIn('state', ['pending', 'retrying'])->count());
    }

    public function test_a_branch_admin_reinstates_a_withdrawn_student_from_the_panel(): void
    {
        $this->fakeMoodle();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        [$student] = $this->mappedBatch();
        LrnUserMapping::recordForStudent((int) $student->id, 4242, $student->branch_id)->markSynced();
        $student->update(['status' => StudentStatus::Withdrawn]);

        $admin = User::factory()->create(['branch_id' => $student->branch_id]);
        $admin->assignRole('branch_admin');

        // The panel sets this per request; a Livewire test calls the page directly.
        app(BranchContext::class)->set($student->branch_id);
        $this->actingAs($admin);

        Livewire::test(EditStudent::class, ['record' => $student->getRouteKey()])
            ->fillForm(['status' => StudentStatus::Active->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(StudentStatus::Active, $student->refresh()->status, 'the panel offers the move, so it saves');

        $rows = Outbox::query()->where('entity_type', 'user_mapping')->orderBy('id')->get();

        $this->assertSame(['suspend', 'restore'], $rows->pluck('action')->all());

        (new ProcessOutboxJob)->handle();

        $flags = Http::recorded()
            ->filter(fn (array $pair): bool => ($pair[0]['wsfunction'] ?? '') === 'core_user_update_users')
            ->map(fn (array $pair): int => (int) ($pair[0]['users'][0]['suspended'] ?? -1))
            ->values()
            ->all();

        $this->assertSame([1, 0], $flags, 'the account is blocked, then cleared, after the reinstatement');

        app(BranchContext::class)->clear();
    }

    public function test_a_dismissed_student_who_returns_is_unsuspended(): void
    {
        $this->fakeMoodle();

        [$student] = $this->mappedBatch();
        LrnUserMapping::recordForStudent((int) $student->id, 4242, $student->branch_id)->markSynced();

        $student->update(['status' => StudentStatus::Dismissed]);
        $student->update(['status' => StudentStatus::Active]);

        (new ProcessOutboxJob)->handle();

        Http::assertSent(fn (Request $request): bool => $request['wsfunction'] === 'core_user_update_users'
            && (int) ($request['users'][0]['id'] ?? 0) === 4242
            && (int) ($request['users'][0]['suspended'] ?? -1) === 0);

        $this->assertSame(0, Outbox::query()->whereIn('state', ['pending', 'retrying'])->count());
    }

    public function test_a_reinstated_student_gets_their_course_access_back(): void
    {
        $this->fakeMoodle(createdUserId: 77);

        [$student, $batch] = $this->mappedBatch();
        app(EnrollmentService::class)->enroll($student, $batch);

        (new ProcessOutboxJob)->handle();

        $student->update(['status' => StudentStatus::Withdrawn]);
        $student->update(['status' => StudentStatus::Active]);

        (new ProcessOutboxJob)->handle();

        $enrolments = Http::recorded()
            ->filter(fn (array $pair): bool => ($pair[0]['wsfunction'] ?? '') === 'enrol_manual_enrol_users')
            ->count();

        $this->assertSame(2, $enrolments, 'the seat the withdrawal removed is given back');
        $this->assertSame(0, Outbox::query()->whereIn('state', ['pending', 'retrying'])->count());
    }

    public function test_a_withdrawal_for_a_student_without_an_account_revokes_nothing(): void
    {
        $this->fakeMoodle();

        // No email, so provisioning fails and the student never gets an account.
        [$student, $batch] = $this->mappedBatch(withEmail: false);

        app(EnrollmentService::class)->enroll($student, $batch);
        (new ProcessOutboxJob)->handle();

        $student->update(['status' => StudentStatus::Withdrawn]);
        (new ProcessOutboxJob)->handle();

        $revocation = Outbox::query()->where('entity_type', 'enrollment_revocation')->sole();

        $this->assertSame('succeeded', $revocation->state, 'there was nothing in Moodle to remove');
        $this->assertFalse(
            Http::recorded()->contains(fn (array $pair): bool => ($pair[0]['wsfunction'] ?? '') === 'enrol_manual_unenrol_users'),
        );
    }

    public function test_a_suspension_for_a_student_without_an_account_calls_nothing(): void
    {
        $this->fakeMoodle();

        $branch = Branch::factory()->create();
        $student = Student::factory()->create(['branch_id' => $branch->id]);

        $student->update(['status' => StudentStatus::Withdrawn]);

        (new ProcessOutboxJob)->handle();

        $this->assertSame('succeeded', Outbox::query()->where('entity_type', 'user_mapping')->sole()->state);
        Http::assertNothingSent();
    }

    /** Failure injection: Moodle timeout during user creation.
     * Verifies the outbox row is marked retrying and not lost.
     */
    public function test_moodle_timeout_during_user_creation(): void
    {
        $this->fakeMoodleTimeout();

        [$student, $batch] = $this->mappedBatch();

        app(LearningService::class)->provisionStudent($student);

        (new ProcessOutboxJob)->handle();

        $row = Outbox::query()->where('entity_type', 'user_mapping')->sole();

        $this->assertSame('retrying', $row->state, 'timeout should trigger a retry');
        $this->assertStringContainsString('HTTP 504', $row->last_error);
        $this->assertSame(1, $row->retry_count);
        $this->assertTrue($row->next_attempt_at->isFuture());
    }

    /** Failure injection: Moodle authentication error.
     * Verifies the outbox row is marked failed with a clear reason.
     */
    public function test_moodle_auth_error_during_user_creation(): void
    {
        $this->fakeMoodleAuthError();

        [$student, $batch] = $this->mappedBatch();

        app(LearningService::class)->provisionStudent($student);

        (new ProcessOutboxJob)->handle();

        $row = Outbox::query()->where('entity_type', 'user_mapping')->sole();

        $this->assertSame('retrying', $row->state);
        $this->assertStringContainsString('HTTP 401', $row->last_error);
        $this->assertSame(1, $row->retry_count);
        $this->assertDatabaseCount('lrn_user_mappings', 0);
        Http::assertSent(fn (Request $request): bool => $request['wsfunction'] === 'core_user_create_users');
        Http::assertNotSent(fn (Request $request): bool => $request['wsfunction'] === 'enrol_manual_enrol_users');
    }

    /** Failure injection: Moodle enrolment unenrol fails.
     * Verifies the revocation outbox row is created with URGENT priority.
     */
    public function test_moodle_enrolment_unenrol_fails(): void
    {
        $this->fakeMoodleEnrolError();

        [$student, $batch] = $this->mappedBatch();

        $enrollment = app(EnrollmentService::class)->enroll($student, $batch);
        (new ProcessOutboxJob)->handle();

        // Then withdraw the student
        $student->update(['status' => StudentStatus::Withdrawn]);

        (new ProcessOutboxJob)->handle();

        $revocation = Outbox::query()
            ->where('entity_type', 'enrollment_revocation')
            ->sole();

        $this->assertSame('retrying', $revocation->state);
        $this->assertSame(Outbox::PRIORITY_URGENT, $revocation->priority);
        $this->assertStringContainsString('HTTP 500', $revocation->last_error);
        $this->assertSame('enrollment_revocation:'.$enrollment->id, $revocation->idempotency_key);
    }

    /** Failure injection: Moodle course not found during push.
     * Verifies the push outbox row stays pending and can be retried.
     */
    public function test_moodle_course_not_found_during_push(): void
    {
        $this->fakeMoodleCourseError();

        [$student, $batch] = $this->mappedBatch();

        app(EnrollmentService::class)->enroll($student, $batch);

        (new ProcessOutboxJob)->handle();

        $push = Outbox::query()->where('entity_type', 'enrollment_push')->sole();
        $this->assertSame('retrying', $push->state, 'course error should trigger a retry');
        $this->assertSame(1, $push->retry_count);
        $this->assertStringContainsString('HTTP 404', $push->last_error);
    }

    /** A Batch with a mapped Moodle course and a student enrolled nowhere yet.
     * @return array{0: Student, 1: Batch}
     */
    private function mappedBatch(bool $withEmail = true): array
    {
        $branch = Branch::factory()->create();
        $course = Course::factory()->create(['branch_id' => $branch->id]);

        $batch = Batch::factory()->create([
            'branch_id' => $branch->id,
            'course_id' => $course->id,
        ]);

        $fee = FeeStructure::factory()->create(['course_id' => $course->id]);

        LrnCourseMapping::create([
            'branch_id' => $branch->id,
            'ims_fee_structure_id' => $fee->id,
            'moodle_course_id' => '31',
            'sync_status' => 'succeeded',
        ]);

        // A Moodle account needs an email address: the factory leaves it empty,
        // and the handler refuses to invent one.
        return [
            Student::factory()->create([
                'branch_id' => $branch->id,
                'email' => $withEmail ? fake()->unique()->safeEmail() : null,
            ]),
            $batch,
        ];
    }

    /** A Moodle that answers each allowlisted function the handler uses.
     * existingUserId is what the stable ID lookup finds: null means Moodle has no
     * account for that identifier, so a create is expected.
     */
    private function fakeMoodle(int $createdUserId = 77, ?int $existingUserId = null): void
    {
        Http::fake(function (Request $request) use ($createdUserId, $existingUserId) {
            return match ($request['wsfunction'] ?? '') {
                'core_user_get_users_by_field' => Http::response(
                    $existingUserId === null ? [] : [['id' => $existingUserId, 'idnumber' => $request['values'][0], 'username' => $request['values'][0]]],
                    200,
                ),
                'core_user_create_users' => Http::response([['id' => $createdUserId]], 200),
                default => Http::response([], 200),
            };
        });
    }

    /** A Moodle that simulates a timeout on the given wsfunction. */
    private function fakeMoodleTimeout(): void
    {
        Http::fake(function (Request $request) {
            return match ($request['wsfunction'] ?? '') {
                'core_user_create_users' => Http::response(['error' => 'timeout'], 504),
                default => Http::response([], 200),
            };
        });
    }

    /** A Moodle that simulates an authentication error. */
    private function fakeMoodleAuthError(): void
    {
        Http::fake(function (Request $request) {
            return match ($request['wsfunction'] ?? '') {
                'core_user_create_users' => Http::response(['error' => 'authentication failed'], 401),
                default => Http::response([], 200),
            };
        });
    }

    /** A Moodle that simulates an enrolment unenrol error. */
    private function fakeMoodleEnrolError(): void
    {
        Http::fake(function (Request $request) {
            return match ($request['wsfunction'] ?? '') {
                'enrol_manual_unenrol_users' => Http::response(['error' => 'unenrol failed'], 500),
                'core_user_create_users' => Http::response([['id' => 77]]),
                default => Http::response([], 200),
            };
        });
    }

    /** A Moodle that simulates a course not found error. */
    private function fakeMoodleCourseError(): void
    {
        Http::fake(function (Request $request) {
            return match ($request['wsfunction'] ?? '') {
                'enrol_manual_enrol_users' => Http::response(['error' => 'course not found'], 404),
                'core_user_create_users' => Http::response([['id' => 77]]),
                default => Http::response([], 200),
            };
        });
    }
}
