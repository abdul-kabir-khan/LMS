<?php

declare(strict_types=1);

namespace App\Modules\Learning\Services;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Models\LrnProgressSnapshot;
use App\Modules\Learning\Moodle\MoodleWebService;
use Illuminate\Support\Carbon;

/**
 * Reads one enrolment's learning progress from Moodle and stores today's
 * snapshot (DATA_MODEL.md §3.6, API_AND_INTEGRATION.md §3.5).
 *
 * A pull is read-only on the Moodle side, so it is safe to repeat. The snapshot
 * is written once, after every call has answered: a half-read state is not a
 * fact, and writing it would make a later failure look like a student's drop in
 * engagement.
 *
 * Only allowlisted functions are used (docs §3.2):
 * `core_completion_get_activities_completion_status`, `gradereport_user_get_grade_items`.
 * Last access is read from the course roster by the caller, which already has
 * it, rather than repeating the roster call per enrolment.
 */
final class MoodleProgressPuller
{
    /**
     * Pull and store the snapshot for one enrolment.
     *
     * @param  int|null  $lastAccessTimestamp  Moodle's `lastcourseaccess` for the user, in seconds
     *
     * @throws \RuntimeException when Moodle cannot be reached or answers with an error payload
     */
    public function pull(
        Enrollment $enrollment,
        int $moodleUserId,
        int $moodleCourseId,
        ?int $lastAccessTimestamp,
        MoodleWebService $moodle,
    ): LrnProgressSnapshot {
        $completion = $this->completion($moodle, $moodleCourseId, $moodleUserId);
        $grade = $this->grade($moodle, $moodleCourseId, $moodleUserId);

        return LrnProgressSnapshot::recordForDay((int) $enrollment->id, [
            'completion_percent' => $completion['completion_percent'],
            'activities_completed' => $completion['activities_completed'],
            'activities_total' => $completion['activities_total'],
            'course_grade' => $grade,
            'last_access_at' => $lastAccessTimestamp === null || $lastAccessTimestamp <= 0
                ? null
                : Carbon::createFromTimestampUTC($lastAccessTimestamp),
        ]);
    }

    /**
     * Activity completion from `core_completion_get_activities_completion_status`.
     *
     * Moodle reports an entry per course module with a `tracking` mode: 0 means
     * the activity does not track completion, so it is not part of the total.
     * `state` 1 (complete) and 2 (complete pass) count as done; 3
     * (complete fail) is work the student did, so it counts as an activity
     * finished but is not a pass — the percentage is about activity, not grade.
     *
     * When the course tracks nothing, every value is null: "not tracked" is not
     * "0%" (docs §3.4), and a reported 0 would be a false claim about the
     * student.
     *
     * @return array{completion_percent: int|null, activities_completed: int|null, activities_total: int|null}
     */
    private function completion(MoodleWebService $moodle, int $courseId, int $userId): array
    {
        $response = $moodle->call('core_completion_get_activities_completion_status', [
            'courseid' => $courseId,
            'userid' => $userId,
        ]);

        $activities = $response['statuses'] ?? null;
        if (! is_array($activities) || ! array_is_list($activities) || ! empty($response['warnings'])) {
            throw new \RuntimeException('Moodle returned incomplete activity progress.');
        }

        $total = $completed = 0;
        foreach ($activities as $activity) {
            if (! is_array($activity) || ! in_array($activity['tracking'] ?? null, [0, 1, 2, '0', '1', '2'], true)) {
                throw new \RuntimeException('Invalid Moodle activity tracking mode.');
            }
            if ((int) $activity['tracking'] === 0) {
                continue;
            }
            if (! in_array($activity['state'] ?? null, [0, 1, 2, 3, 4, '0', '1', '2', '3', '4'], true)) {
                throw new \RuntimeException('Invalid Moodle activity state.');
            }
            $total++;
            // Includes completed attempts with a hidden failing grade.
            if ((int) $activity['state'] !== 0) {
                $completed++;
            }
        }

        if ($total === 0) {
            return $this->untracked();
        }

        // A whole percent is enough for a trend and cannot drift between
        // databases over a float; Moodle itself reports integers here.
        return [
            'completion_percent' => (int) round($completed / $total * 100),
            'activities_completed' => $completed,
            'activities_total' => $total,
        ];
    }

    /**
     * The course-level grade from `gradereport_user_get_grade_items`.
     *
     * The payload carries every grade item; the course total is the one whose
     * `itemtype` is `course`. `graderaw` is null until the course is graded, and
     * that null is stored as null rather than 0.
     */
    private function grade(MoodleWebService $moodle, int $courseId, int $userId): ?float
    {
        $response = $moodle->call('gradereport_user_get_grade_items', [
            'courseid' => $courseId,
            'userid' => $userId,
        ]);

        $userGrades = $response['usergrades'] ?? null;
        if (! is_array($userGrades) || count($userGrades) !== 1 || ! is_array($userGrades[0] ?? null)
            || ! empty($response['warnings']) || (int) ($userGrades[0]['userid'] ?? $userId) !== $userId) {
            throw new \RuntimeException('Moodle did not return a grade report for the requested learner.');
        }
        $items = $userGrades[0]['gradeitems'] ?? null;
        if (! is_array($items)) {
            throw new \RuntimeException('Incomplete Moodle grade items.');
        }

        foreach ($items as $item) {
            if (! is_array($item) || ($item['itemtype'] ?? null) !== 'course') {
                continue;
            }

            if (! empty($item['gradeishidden']) || ! empty($item['gradehiddenbydate'])) {
                return null;
            }

            $raw = $item['graderaw'] ?? null;

            return is_numeric($raw) ? round((float) $raw, 2) : null;
        }

        return null;
    }

    /** @return array{completion_percent: null, activities_completed: null, activities_total: null} */
    private function untracked(): array
    {
        return [
            'completion_percent' => null,
            'activities_completed' => null,
            'activities_total' => null,
        ];
    }
}
