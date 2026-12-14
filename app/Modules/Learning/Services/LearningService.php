<?php

declare(strict_types=1);

namespace App\Modules\Learning\Services;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Finance\Services\FinanceService;
use App\Modules\Learning\Models\LrnCourseMapping;
use App\Modules\Learning\Models\LrnProgressSnapshot;
use App\Modules\Learning\Models\LrnUserMapping;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Handles Moodle integration operations: sync, user provisioning, course mapping,
 * and enrollment push/pull.
 *
 * All Moodle interaction goes through the allowlisted WS functions
 * (API_AND_INTEGRATION.md §3.2). Synchronous calls in-request are prohibited
 * — write an outbox row; let a worker do it (ADR-008).
 */
final class LearningService
{
    /**
     * Claim a Moodle course and map it to an IMS fee structure.
     *
     * Creates the mapping record with `pending` sync status. A worker later
     * finalizes it after validating the Moodle course exists.
     */
    public function claimCourseMapping(int $branchId, int $imsFeeStructureId, ?string $moodleCourseId = null): LrnCourseMapping
    {
        // A branch administrator may only claim for the branch they act in; the
        // context is null exactly for institute-level actors (ADR-010), who see
        // every branch and may claim anywhere.
        $actorBranchId = app(BranchContext::class)->id();

        if ($actorBranchId !== null && $actorBranchId !== $branchId) {
            throw ValidationException::withMessages([
                'branch_id' => __('learning.mapping.branch_not_own'),
            ]);
        }

        Branch::query()->findOrFail($branchId);

        // A mapping is keyed by (branch, fee structure) and an enrolment is
        // resolved by its fee structure alone, so a price may only be claimed
        // by the branch that owns its course. Anything else writes a row no
        // enrolment could ever follow.
        $feeStructure = FeeStructure::query()->findOrFail($imsFeeStructureId);

        $courseBranchId = Course::withoutBranchScope(
            // @allow-cross-branch: the claim is checked against the price's own course, not the actor's branch
            fn (): ?int => Course::query()->whereKey($feeStructure->course_id)->value('branch_id'),
        );

        if ($courseBranchId !== $branchId) {
            throw ValidationException::withMessages([
                'ims_fee_structure_id' => __('learning.mapping.course_not_in_branch'),
            ]);
        }

        return DB::transaction(function () use ($branchId, $imsFeeStructureId, $moodleCourseId): LrnCourseMapping {
            $mapping = LrnCourseMapping::query()
                ->where('branch_id', $branchId)
                ->where('ims_fee_structure_id', $imsFeeStructureId)
                ->first();

            if ($mapping !== null) {
                // A re-claim may name the course for the first time.
                if ($moodleCourseId !== null && $mapping->moodle_course_id !== $moodleCourseId) {
                    $mapping->forceFill(['moodle_course_id' => $moodleCourseId])->save();
                }

                return $mapping;
            }

            return LrnCourseMapping::create([
                'branch_id' => $branchId,
                'ims_fee_structure_id' => $imsFeeStructureId,
                'moodle_course_id' => $moodleCourseId,
                'moodle_category_code' => null,
                'sync_status' => 'pending',
            ]);
        });
    }

    /**
     * Push an enrollment from IMS to Moodle.
     *
     * Writes the outbox record; the actual WS call is done by a drained worker.
     *
     * The Moodle course is an argument because an enrolment stores no such id:
     * it is resolved by the caller from `lrn_course_mappings` via
     * `moodleCourseIdFor()`. Keeping it an argument means a producer can push
     * for a course the enrolment's own fee structure never mapped.
     */
    public function pushEnrollmentToMoodle(int $enrollmentId, string $moodleCourseId, string $role = 'student'): bool
    {
        $enrollment = $this->isMoodleCourseId($moodleCourseId)
            ? Enrollment::query()->whereKey($enrollmentId)->first()
            : null;

        if (! $enrollment instanceof Enrollment) {
            return false;
        }

        Outbox::enqueue([
            'entity_type' => 'enrollment_push',
            'entity_id' => $enrollmentId,
            // The row's branch comes from the enrolment, not the actor: a super
            // administrator has no branch context, and the job still belongs to
            // the branch whose student it names.
            'branch_id' => (int) $enrollment->branch_id,
            'action' => 'push',
            'priority' => Outbox::PRIORITY_NORMAL,
            'payload' => [
                'enrollment_id' => $enrollmentId,
                'moodle_course_id' => $moodleCourseId,
                'role' => $role,
            ],
            'state' => 'pending',
            'idempotency_key' => 'enrollment_push:'.$enrollmentId.':'.$moodleCourseId,
        ]);

        return true;
    }

    /**
     * Revoke a Moodle enrollment when a student is withdrawn or suspended.
     *
     * Records the revocation intent in the outbox; a worker performs the actual
     * `enrol_manual_unenrol_users` call. The course is an argument for the same
     * reason it is on the push: it is resolved by the caller, not stored on the
     * enrolment.
     *
     * A revocation outranks queued pushes: leaving a withdrawn student with
     * Moodle access until a backfill drains is a security problem, not a lag.
     */
    public function revokeMoodleEnrollment(int $enrollmentId, string $moodleCourseId): bool
    {
        $enrollment = $this->isMoodleCourseId($moodleCourseId)
            ? Enrollment::query()->whereKey($enrollmentId)->first()
            : null;

        if (! $enrollment instanceof Enrollment) {
            return false;
        }

        // A revocation outranks queued pushes: leaving a withdrawn student with
        // Moodle access until a backfill drains is a security problem, not a lag.
        Outbox::enqueue([
            'entity_type' => 'enrollment_revocation',
            'entity_id' => $enrollmentId,
            'branch_id' => (int) $enrollment->branch_id,
            'action' => 'revoke',
            'priority' => Outbox::PRIORITY_URGENT,
            'payload' => [
                'enrollment_id' => $enrollmentId,
                // The worker needs the course to unenrol from, and the payload
                // is its only input; without this the row could never be
                // delivered after the mapping row changed.
                'moodle_course_id' => $moodleCourseId,
            ],
            'state' => 'pending',
            'idempotency_key' => 'enrollment_revocation:'.$enrollmentId,
        ]);

        return true;
    }

    /**
     * Whether a caller-supplied course id can be sent to Moodle.
     *
     * Moodle wants a positive integer. Refusing here means a typo is a `false`
     * the caller sees, not an outbox row that spends its attempts and dies.
     */
    private function isMoodleCourseId(string $moodleCourseId): bool
    {
        return filter_var($moodleCourseId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
    }

    /**
     * The Moodle course an enrolment belongs to, or null when its fee structure
     * claims no Moodle course yet.
     */
    public function moodleCourseIdFor(Enrollment $enrollment): ?string
    {
        if ($enrollment->learning_course_id) {
            return (string) $enrollment->learning_course_id;
        }
        if ($enrollment->fee_structure_id === null) {
            return null;
        }

        $courseId = LrnCourseMapping::query()
            ->where('branch_id', $enrollment->branch_id)
            ->where('ims_fee_structure_id', $enrollment->fee_structure_id)
            ->value('moodle_course_id');

        return is_string($courseId) && $courseId !== '' ? $courseId : null;
    }

    /**
     * Queue the provisioning of a student's Moodle account.
     *
     * A push cannot enrol a student who has no Moodle user id, and nothing else
     * creates one: the account is made from this row by a worker, so a Moodle
     * outage leaves work on Integration Issues instead of an admission that
     * failed. Keyed by the student and the action, so a burst of edits or a
     * second enrolment collapses into one call while the row is still live, and
     * a suspension is not deduplicated away by a queued sync.
     */
    public function provisionStudent(Student $student): void
    {
        $this->queueStudentAccount($student, 'sync');
    }

    /**
     * Queue the suspension of a student's Moodle account.
     *
     * A student who is withdrawn or dismissed must not reach Moodle: the
     * user-level `suspended` flag blocks sign-in even where an enrolment row
     * survived (docs §3.4). Queued like every other Moodle call, so a student
     * leaving during an outage is still blocked when Moodle comes back.
     */
    public function suspendMoodleUser(Student $student): void
    {
        $this->queueStudentAccount($student, 'suspend');
    }

    /**
     * Queue the clearing of a student's Moodle suspension.
     *
     * A record that leaves `withdrawn` or `dismissed` for `active` must be able
     * to sign in again, or the student comes back and Moodle still blocks them.
     */
    public function restoreMoodleUser(Student $student): void
    {
        $this->queueStudentAccount($student, 'restore');
    }

    /**
     * One row about a student's Moodle account.
     *
     * The key carries the action, so a pending sync row cannot stand in for a
     * suspension: the two are different work on the same account.
     */
    private function queueStudentAccount(Student $student, string $action): void
    {
        Outbox::enqueue([
            'entity_type' => 'user_mapping',
            'entity_id' => $student->id,
            // The row is about a student, so it belongs to the student's branch,
            // not to the actor that happened to trigger it.
            'branch_id' => (int) $student->branch_id,
            'action' => $action,
            'payload' => ['student_id' => $student->id],
            'state' => 'pending',
            'idempotency_key' => 'user_mapping:'.$student->id.':'.$action,
        ]);
    }

    /**
     * Queue the push for a newly created enrolment.
     *
     * Returns false when the course is not mapped yet: there is nowhere to push
     * to, and the claim that names the course is a separate staff action.
     *
     * A student with no Moodle account gets a provisioning row first, so the
     * push that follows has a `userid` to send instead of dying on one.
     */
    public function pushEnrolledStudent(Enrollment $enrollment): bool
    {
        $courseId = $this->moodleCourseIdFor($enrollment);

        if ($courseId === null) {
            return false;
        }

        if (LrnUserMapping::byImsStudentId((int) $enrollment->student_id) === null) {
            $student = $enrollment->student;

            if ($student instanceof Student) {
                $this->provisionStudent($student);
            }
        }

        return $this->pushEnrollmentToMoodle((int) $enrollment->id, $courseId);
    }

    /** Queue the revocation for an enrolment that lost its seat. */
    public function revokeEnrolledStudent(Enrollment $enrollment): bool
    {
        $courseId = $this->moodleCourseIdFor($enrollment);

        return $courseId !== null && $this->revokeMoodleEnrollment((int) $enrollment->id, $courseId);
    }

    /** Compare the most recent successful delivery with today's finance decision. */
    public function reconcileAccess(bool $preview): int
    {
        $count = 0;
        $enrollments = Enrollment::query()->whereNotNull('learning_course_id')
            ->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Completed])
            ->whereHas('student', fn ($q) => $q->where('status', StudentStatus::Active))
            ->whereHas('branch', fn ($q) => $q->where('is_active', true))->with('branch');
        foreach ($enrollments->lazyById(100) as $entry) {
            $late = app(FinanceService::class)->lateForLearning($entry);
            if ($late !== $entry->learning_suspended) {
                $count++;
                if (! $preview) {
                    $this->pushEnrollmentToMoodle($entry->id, (string) $entry->learning_course_id);
                }
            }
        }

        return $count;
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int,LrnProgressSnapshot>
     */
    public function latestSnapshots(array $ids): Collection
    {
        $latest = LrnProgressSnapshot::query()->whereIn('enrollment_id', $ids)
            ->selectRaw('enrollment_id, max(captured_at) as latest')->groupBy('enrollment_id');

        return LrnProgressSnapshot::query()
            ->joinSub($latest, 'p', fn ($join) => $join->on('p.enrollment_id', '=', 'lrn_progress_snapshots.enrollment_id')
                ->on('p.latest', '=', 'lrn_progress_snapshots.captured_at'))
            ->select('lrn_progress_snapshots.*')->get()->keyBy('enrollment_id');
    }

    /** Recheck every launch. Moodle still authenticates the user and enforces its own permissions. */
    public function courseUrl(Enrollment $entry): ?string
    {
        $url = rtrim((string) config('moodle.portal_url'), '/');
        if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_QUERY) !== null
            || parse_url($url, PHP_URL_FRAGMENT) !== null || ! $entry->learning_course_id
            || $entry->learning_suspended !== false || ! $entry->lms_synced_at || ! $entry->lms_user_id
            || ! in_array($entry->status, [EnrollmentStatus::Active, EnrollmentStatus::Completed], true)
            || $entry->student?->status !== StudentStatus::Active || $entry->student->branch_id !== $entry->branch_id
            || ! $entry->branch?->is_active || $entry->batch?->branch_id !== $entry->branch_id
            || $entry->batch->status === BatchStatus::Cancelled
            || app(FinanceService::class)->lateForLearning($entry)) {
            return null;
        }
        $mapping = LrnUserMapping::byImsStudentId($entry->student_id);
        if (! $mapping?->isSynced() || $mapping->branch_id !== $entry->branch_id
            || $mapping->moodle_user_id !== (int) $entry->lms_user_id) {
            return null;
        }

        return $url.'/course/view.php?id='.$entry->learning_course_id;
    }
}
