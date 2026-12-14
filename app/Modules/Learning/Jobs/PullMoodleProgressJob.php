<?php

declare(strict_types=1);

namespace App\Modules\Learning\Jobs;

use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Models\LrnCourseMapping;
use App\Modules\Learning\Models\LrnUserMapping;
use App\Modules\Learning\Moodle\MoodleWebService;
use App\Modules\Learning\Services\MoodleProgressPuller;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The nightly pull: completion, grades and last access from Moodle into
 * `lrn_progress_snapshots` (ROADMAP Phase 5, docs §3.5).
 *
 * One readable snapshot per enrolment per day. A pull is not a domain write, so
 * it does not go through the outbox: there is no delivery to guarantee, only a
 * reading to take. A failure is logged with the enrolment it concerns and the
 * run carries on, because one broken course must not hide every other student's
 * progress for the night.
 *
 * Enrolments with no claimed course or no Moodle user are skipped rather than
 * failed: they have nowhere to be read from, and the claim/provisioning is a
 * staff action, not this job's work.
 *
 * An enrolment is only recorded once all of its calls answered: a partial
 * reading is not a fact (docs §3.5, "no partial writes").
 */
final class PullMoodleProgressJob implements ShouldBeUnique, ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** Hundreds of external calls; long, but the scheduler must not stack runs. */
    public int $timeout = 900;

    public int $uniqueFor = 3600;

    public function uniqueId(): string
    {
        return 'pull-moodle-progress';
    }

    /** @return array{captured: int, skipped: int, failed: int} */
    public function handle(): array
    {
        return $this->pull();
    }

    /**
     * Run the pull now, optionally for one branch.
     *
     * @return array{captured: int, skipped: int, failed: int}
     */
    public function pull(?int $branchId = null): array
    {
        $moodle = app(MoodleWebService::class);
        $puller = app(MoodleProgressPuller::class);

        $enrollments = Enrollment::query()
            ->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Completed])
            ->where(fn ($query) => $query->whereNotNull('fee_structure_id')->orWhereNotNull('learning_course_id'))
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get(['id', 'branch_id', 'student_id', 'fee_structure_id', 'learning_course_id', 'status']);

        if ($enrollments->isEmpty()) {
            return ['captured' => 0, 'skipped' => 0, 'failed' => 0];
        }

        // A pull is institute-wide, so it reads mappings from every branch; the
        // branch restriction above already narrowed the enrolments.
        $courseIds = LrnCourseMapping::withoutBranchScope(
            // @allow-cross-branch: the nightly pull covers every branch's courses
            fn () => LrnCourseMapping::query()
                ->whereIn('ims_fee_structure_id', $enrollments->pluck('fee_structure_id')->unique()->all())
                ->whereNotNull('moodle_course_id')
                ->get(['branch_id', 'ims_fee_structure_id', 'moodle_course_id'])
                ->mapWithKeys(fn (LrnCourseMapping $mapping) => [
                    $mapping->branch_id.'-'.$mapping->ims_fee_structure_id => $mapping->moodle_course_id,
                ])
                ->all(),
        );

        $userIds = LrnUserMapping::query()
            ->whereIn('ims_student_id', $enrollments->pluck('student_id')->unique()->all())
            ->pluck('moodle_user_id', 'ims_student_id')
            ->all();

        $counts = ['captured' => 0, 'skipped' => 0, 'failed' => 0];

        /** @var array<int, array<int, int>> $lastAccessByCourse Moodle course id => user id => timestamp */
        $lastAccessByCourse = [];

        foreach ($enrollments as $enrollment) {
            // A fee change must never redirect historic progress to another classroom.
            $moodleCourseId = $enrollment->learning_course_id
                ?? $courseIds[$enrollment->branch_id.'-'.$enrollment->fee_structure_id] ?? null;
            $moodleUserId = $userIds[$enrollment->student_id] ?? null;

            if (filter_var($moodleCourseId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false || $moodleUserId === null) {
                $counts['skipped']++;

                continue;
            }

            $courseId = (int) $moodleCourseId;

            try {
                if (! array_key_exists($courseId, $lastAccessByCourse)) {
                    $lastAccessByCourse[$courseId] = $this->rosterLastAccess($moodle, $courseId);
                }

                $puller->pull(
                    $enrollment,
                    (int) $moodleUserId,
                    $courseId,
                    $lastAccessByCourse[$courseId][(int) $moodleUserId] ?? null,
                    $moodle,
                );

                $counts['captured']++;
            } catch (Throwable $e) {
                $counts['failed']++;

                Log::warning('The Moodle progress pull failed for one enrolment; the rest of the run continues.', [
                    'enrollment_id' => $enrollment->id,
                    'branch_id' => $enrollment->branch_id,
                    'moodle_course_id' => $courseId,
                    'moodle_user_id' => (int) $moodleUserId,
                    'error' => $e::class,
                ]);
            }
        }

        if ($counts['failed'] > 0) {
            Log::warning('The Moodle progress pull finished with failures.', $counts);
        }

        return $counts;
    }

    /**
     * Last course access per user, from one roster call for the whole course.
     *
     * `core_enrol_get_enrolled_users` is the allowlisted source of
     * `lastcourseaccess` (docs §3.2); calling it per enrolment would read the
     * same roster once per student in the batch.
     *
     * @return array<int, int>
     */
    private function rosterLastAccess(MoodleWebService $moodle, int $courseId): array
    {
        $roster = $moodle->call('core_enrol_get_enrolled_users', ['courseid' => $courseId]);

        $lastAccess = [];

        foreach ($roster as $user) {
            if (! is_array($user) || ! isset($user['id'])) {
                continue;
            }

            $lastAccess[(int) $user['id']] = (int) ($user['lastcourseaccess'] ?? 0);
        }

        return $lastAccess;
    }
}
