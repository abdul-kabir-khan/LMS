<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Learning\Jobs\PullMoodleProgressJob;
use App\Modules\Learning\Models\LrnCourseMapping;
use App\Modules\Learning\Models\LrnProgressSnapshot;
use App\Modules\Learning\Models\LrnUserMapping;
use App\Modules\Platform\Models\Branch;
use App\Modules\Students\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The nightly pull fills `lrn_progress_snapshots` (ROADMAP Phase 5).
 *
 * It reads only the allowlisted Moodle functions, writes one row per enrolment
 * per day, and treats "not tracked" as null rather than 0%. A failure for one
 * student is logged and skipped, never written as if it were a reading.
 */
final class ProgressSnapshotPullTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'moodle.base_url' => 'https://moodle.test',
            'moodle.token' => 'test-token',
        ]);
    }

    public function test_it_stores_a_daily_snapshot_from_moodle(): void
    {
        $this->fakeMoodle();

        $enrollment = $this->enrolledStudent(31, 4242);

        $counts = (new PullMoodleProgressJob)->pull();

        $this->assertSame(['captured' => 1, 'skipped' => 0, 'failed' => 0], $counts);

        $snapshot = LrnProgressSnapshot::query()->sole();

        $this->assertSame($enrollment->id, $snapshot->enrollment_id);
        $this->assertSame(50, $snapshot->completion_percent);
        $this->assertSame(1, $snapshot->activities_completed);
        $this->assertSame(2, $snapshot->activities_total);
        $this->assertSame(72.5, $snapshot->course_grade);
        $this->assertSame(1765284000, $snapshot->last_access_at?->getTimestamp(), 'Moodle\'s lastcourseaccess is stored as-is.');
        $this->assertTrue($snapshot->captured_at->eq(now()->startOfDay()));

        Http::assertSent(function (Request $request): bool {
            return $request['wsfunction'] === 'core_completion_get_activities_completion_status'
                && (int) ($request['courseid'] ?? 0) === 31
                && (int) ($request['userid'] ?? 0) === 4242;
        });

        Http::assertSent(fn (Request $request): bool => $request['wsfunction'] === 'gradereport_user_get_grade_items');
        Http::assertSent(fn (Request $request): bool => $request['wsfunction'] === 'core_enrol_get_enrolled_users');
    }

    public function test_confirmed_classroom_wins_over_a_different_fee_mapping_and_hidden_grades_stay_private(): void
    {
        $enrollment = $this->enrolledStudent(31, 4242);
        $enrollment->forceFill(['learning_course_id' => 44])->save();
        Http::fake(fn (Request $request) => match ($request['wsfunction']) {
            'core_enrol_get_enrolled_users' => Http::response([['id' => 4242]]),
            'core_completion_get_activities_completion_status' => Http::response([
                'statuses' => [['cmid' => '4', 'tracking' => '2', 'state' => 1, 'valueused' => false]],
                'warnings' => [],
            ]),
            'gradereport_user_get_grade_items' => Http::response([
                'usergrades' => [['userid' => 4242, 'gradeitems' => [
                    ['itemtype' => 'course', 'graderaw' => 95, 'gradeishidden' => true],
                ]]],
            ]),
            default => Http::response([], 500),
        });

        $this->assertSame(1, (new PullMoodleProgressJob)->pull()['captured']);
        $snapshot = LrnProgressSnapshot::query()->sole();
        $this->assertSame(100, $snapshot->completion_percent);
        $this->assertNull($snapshot->course_grade);
        Http::assertNotSent(fn (Request $request) => (int) $request['courseid'] !== 44);
    }

    public function test_a_malformed_activity_response_does_not_erase_a_reading(): void
    {
        $this->enrolledStudent(31, 4242);
        $valid = true;
        Http::fake(function (Request $request) use (&$valid) {
            return match ($request['wsfunction']) {
                'core_enrol_get_enrolled_users' => Http::response([['id' => 4242]]),
                'core_completion_get_activities_completion_status' => Http::response($valid
                    ? ['statuses' => [['tracking' => 1, 'state' => 0]]]
                    : ['completionstatus' => ['completed' => true]]),
                'gradereport_user_get_grade_items' => Http::response(['usergrades' => [['gradeitems' => []]]]),
                default => Http::response([], 500),
            };
        });
        $this->assertSame(1, (new PullMoodleProgressJob)->pull()['captured']);
        $valid = false;
        $this->assertSame(1, (new PullMoodleProgressJob)->pull()['failed']);
        $this->assertSame(0, LrnProgressSnapshot::query()->sole()->completion_percent);
    }

    public function test_a_second_pull_on_the_same_day_updates_the_one_row(): void
    {
        $grade = 72.5;

        Http::fake(function (Request $request) use (&$grade) {
            return match ($request['wsfunction']) {
                'core_enrol_get_enrolled_users' => Http::response([['id' => 4242, 'lastcourseaccess' => 0]], 200),
                'core_completion_get_activities_completion_status' => Http::response(['statuses' => [], 'warnings' => []], 200),
                'gradereport_user_get_grade_items' => Http::response([
                    'usergrades' => [['gradeitems' => [['itemtype' => 'course', 'graderaw' => $grade]]]],
                ], 200),
                default => Http::response([], 500),
            };
        });

        $this->enrolledStudent(31, 4242);

        (new PullMoodleProgressJob)->pull();

        $this->assertSame(72.5, LrnProgressSnapshot::query()->sole()->course_grade);

        $grade = 88.0;

        (new PullMoodleProgressJob)->pull();

        $snapshot = LrnProgressSnapshot::query()->sole();

        $this->assertSame(88.0, $snapshot->course_grade, 'A re-run replaces the day instead of adding a second reading.');
    }

    public function test_completion_tracking_off_stores_null_instead_of_zero(): void
    {
        Http::fake(function (Request $request) {
            return match ($request['wsfunction']) {
                'core_enrol_get_enrolled_users' => Http::response([['id' => 4242, 'lastcourseaccess' => 0]], 200),
                'core_completion_get_activities_completion_status' => Http::response([
                    'statuses' => [
                        ['cmid' => 1, 'tracking' => 0, 'state' => 0],
                    ],
                    'warnings' => [],
                ], 200),
                'gradereport_user_get_grade_items' => Http::response([
                    'usergrades' => [
                        ['gradeitems' => [['itemtype' => 'course', 'graderaw' => null]]],
                    ],
                ], 200),
                default => Http::response([], 500),
            };
        });

        $this->enrolledStudent(31, 4242);

        (new PullMoodleProgressJob)->pull();

        $snapshot = LrnProgressSnapshot::query()->sole();

        $this->assertNull($snapshot->completion_percent);
        $this->assertNull($snapshot->activities_total);
        $this->assertNull($snapshot->course_grade);
        $this->assertNull($snapshot->last_access_at);
    }

    public function test_one_failure_is_skipped_and_writes_nothing_for_that_student(): void
    {
        $batch = $this->batch();
        $fee = $this->feeFor($batch);

        $this->mapCourse($fee, '31', $batch->branch_id);

        $failing = $this->enrollmentFor($batch, $fee);
        $succeeding = $this->enrollmentFor($batch, $fee);

        LrnUserMapping::recordForStudent((int) $failing->student_id, 1111, $batch->branch_id);
        LrnUserMapping::recordForStudent((int) $succeeding->student_id, 2222, $batch->branch_id);

        Http::fake(function (Request $request) {
            if ($request['wsfunction'] === 'core_enrol_get_enrolled_users') {
                return Http::response([
                    ['id' => 1111, 'lastcourseaccess' => 0],
                    ['id' => 2222, 'lastcourseaccess' => 0],
                ], 200);
            }

            if ((int) ($request['userid'] ?? 0) === 1111) {
                return Http::response(['exception' => 'moodle_exception', 'errorcode' => 'invalidcourse', 'message' => 'Course is gone'], 200);
            }

            return match ($request['wsfunction']) {
                'core_completion_get_activities_completion_status' => Http::response([
                    'statuses' => [
                        ['cmid' => 1, 'tracking' => 2, 'state' => 1],
                    ],
                    'warnings' => [],
                ], 200),
                default => Http::response([
                    'usergrades' => [['gradeitems' => [['itemtype' => 'course', 'graderaw' => 90]]]],
                ], 200),
            };
        });

        $counts = (new PullMoodleProgressJob)->pull();

        $this->assertSame(1, $counts['captured']);
        $this->assertSame(1, $counts['failed']);
        $this->assertSame(1, LrnProgressSnapshot::query()->count(), 'A half-read state is not stored.');
        $this->assertSame($succeeding->id, LrnProgressSnapshot::query()->sole()->enrollment_id);
    }

    public function test_an_enrolment_without_a_mapping_or_moodle_user_is_skipped(): void
    {
        Http::fake();

        $batch = $this->batch();
        $fee = $this->feeFor($batch);

        $this->enrollmentFor($batch, $fee);
        $this->assertSame(0, LrnProgressSnapshot::query()->count());

        $counts = (new PullMoodleProgressJob)->pull();

        $this->assertSame(1, $counts['skipped']);
        $this->assertSame(0, LrnProgressSnapshot::query()->count());
        Http::assertNothingSent();
    }

    public function test_the_command_reports_a_clean_run(): void
    {
        $this->fakeMoodle();
        $this->enrolledStudent(31, 4242);

        $this->artisan('learning:pull-progress')
            ->expectsOutputToContain('1 captured')
            ->assertExitCode(0);
    }

    /**
     * Moodle's answers for one healthy course.
     *
     * Two tracked activities, one complete, and a course grade.
     */
    private function fakeMoodle(float $grade = 72.5): void
    {
        Http::fake(function (Request $request) use ($grade) {
            return match ($request['wsfunction']) {
                'core_enrol_get_enrolled_users' => Http::response([
                    ['id' => 4242, 'lastcourseaccess' => 1765284000],
                ], 200),
                'core_completion_get_activities_completion_status' => Http::response([
                    'statuses' => [
                        ['cmid' => 1, 'tracking' => 2, 'state' => 1],
                        ['cmid' => 2, 'tracking' => 2, 'state' => 0],
                    ],
                    'warnings' => [],
                ], 200),
                'gradereport_user_get_grade_items' => Http::response([
                    'usergrades' => [
                        ['gradeitems' => [['itemtype' => 'course', 'graderaw' => $grade]]],
                    ],
                ], 200),
                default => Http::response([], 500),
            };
        });
    }

    private function enrolledStudent(int $moodleCourseId, int $moodleUserId): Enrollment
    {
        $batch = $this->batch();
        $fee = $this->feeFor($batch);

        $this->mapCourse($fee, (string) $moodleCourseId, $batch->branch_id);

        $enrollment = $this->enrollmentFor($batch, $fee);

        LrnUserMapping::recordForStudent((int) $enrollment->student_id, $moodleUserId, $batch->branch_id);

        return $enrollment;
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

    private function enrollmentFor(Batch $batch, FeeStructure $fee): Enrollment
    {
        return Enrollment::factory()->create([
            'batch_id' => $batch->id,
            'branch_id' => $batch->branch_id,
            'student_id' => Student::factory()->create(['branch_id' => $batch->branch_id])->id,
            'fee_structure_id' => $fee->id,
            'status' => EnrollmentStatus::Active,
        ]);
    }

    private function mapCourse(FeeStructure $fee, string $moodleCourseId, int $branchId): LrnCourseMapping
    {
        return LrnCourseMapping::create([
            'branch_id' => $branchId,
            'ims_fee_structure_id' => $fee->id,
            'moodle_course_id' => $moodleCourseId,
            'sync_status' => 'succeeded',
        ]);
    }
}
