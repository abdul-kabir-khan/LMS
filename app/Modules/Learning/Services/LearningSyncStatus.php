<?php

declare(strict_types=1);

namespace App\Modules\Learning\Services;

use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Enums\LrnSyncState;
use App\Modules\Learning\Models\LrnCourseMapping;
use App\Modules\Learning\Models\LrnProgressSnapshot;
use App\Modules\Learning\Models\LrnUserMapping;
use App\Modules\Learning\Support\MoodleSyncStatus;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Read-only answers about a student's or an enrolment's Moodle state
 * (ROADMAP Phase 5, "sync status per student and per enrolment").
 *
 * This is the one place the rest of the product asks that question, so the
 * student list, the batch roster and any later report cannot disagree about
 * what "synced" means.
 *
 * It stores nothing and calls Moodle for nothing: every answer comes from the
 * mapping rows, the enrolment's push timestamp and the newest snapshot.
 *
 * Branch scoping is enforced here, not only in the screens: a caller acting in
 * one branch gets a 404 for another branch's student or enrolment, the same
 * answer a scoped query would give.
 */
final class LearningSyncStatus
{
    /** The student's Moodle account, without any course context. */
    public function forStudent(Student $student): MoodleSyncStatus
    {
        $this->assertBranch((int) $student->branch_id, Student::class);

        $mapping = LrnUserMapping::byImsStudentId((int) $student->id);

        if ($mapping === null) {
            return new MoodleSyncStatus(state: LrnSyncState::NotProvisioned);
        }

        return new MoodleSyncStatus(
            state: $mapping->isSynced() ? LrnSyncState::Synced : LrnSyncState::Pending,
            moodleUserId: (int) $mapping->moodle_user_id,
            pushedAt: $mapping->last_sync_at,
        );
    }

    /**
     * One enrolment's state: the course claim, the student's Moodle account,
     * the push, and the newest progress reading.
     */
    public function forEnrollment(Enrollment $enrollment): MoodleSyncStatus
    {
        $this->assertBranch((int) $enrollment->branch_id, Enrollment::class);

        $courseMapping = $enrollment->fee_structure_id === null
            ? null
            : LrnCourseMapping::query()
                ->where('branch_id', $enrollment->branch_id)
                ->where('ims_fee_structure_id', $enrollment->fee_structure_id)
                ->first();

        $rawCourseId = $courseMapping?->moodle_course_id;
        $moodleCourseId = is_string($rawCourseId) && $rawCourseId !== '' ? (int) $rawCourseId : null;

        $userMapping = LrnUserMapping::byImsStudentId((int) $enrollment->student_id);
        $snapshot = $this->latestSnapshot($enrollment);

        $facts = [
            'moodleUserId' => $userMapping === null ? null : (int) $userMapping->moodle_user_id,
            'moodleCourseId' => $moodleCourseId,
            'pushedAt' => $enrollment->lms_synced_at,
            'capturedAt' => $snapshot?->captured_at,
            'completionPercent' => $snapshot?->completion_percent,
            'courseGrade' => $snapshot?->course_grade,
            'lastAccessAt' => $snapshot?->last_access_at,
        ];

        // An ended enrolment keeps its history, but its access is gone or on
        // its way out; that is the answer a staff member needs, not "synced".
        if (in_array($enrollment->status, [EnrollmentStatus::Withdrawn, EnrollmentStatus::Cancelled], true)) {
            return new MoodleSyncStatus(LrnSyncState::Revoked, ...$facts);
        }

        if ($moodleCourseId === null) {
            return new MoodleSyncStatus(LrnSyncState::NotMapped, ...$facts);
        }

        if ($userMapping === null) {
            return new MoodleSyncStatus(LrnSyncState::NotProvisioned, ...$facts);
        }

        // A mapping and an account exist, but nothing has recorded a confirmed
        // push: the row may be queued, retrying or dead on Integration Issues.
        if ($enrollment->lms_synced_at === null) {
            return new MoodleSyncStatus(LrnSyncState::Pending, ...$facts);
        }

        return new MoodleSyncStatus(LrnSyncState::Synced, ...$facts);
    }

    private function latestSnapshot(Enrollment $enrollment): ?LrnProgressSnapshot
    {
        return LrnProgressSnapshot::query()
            ->where('enrollment_id', $enrollment->id)
            ->orderByDesc('captured_at')
            ->first();
    }

    /**
     * Refuse another branch's record even when the caller holds a model.
     *
     * @param  class-string  $model
     *
     * @throws ModelNotFoundException when the acting branch is not the record's
     */
    private function assertBranch(int $branchId, string $model): void
    {
        $context = app(BranchContext::class)->id();

        if ($context !== null && $context !== $branchId) {
            throw (new ModelNotFoundException)->setModel($model);
        }
    }
}
