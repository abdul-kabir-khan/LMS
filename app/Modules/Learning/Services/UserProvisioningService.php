<?php

declare(strict_types=1);

namespace App\Modules\Learning\Services;

use App\Modules\Learning\Models\LrnUserMapping;
use App\Modules\Platform\Models\User;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\DB;

/**
 * Handles user provisioning via Moodle web service functions.
 *
 * Uses the allowlisted WS functions documented in API_AND_INTEGRATION.md §3.2:
 * - core_user_create_users
 * - core_user_update_users
 * - core_user_get_users_by_field
 * - core_enrol_get_enrolled_users
 *
 * All external calls go through the outbox pattern (ADR-008) to ensure
 * idempotency and retryability.
 *
 * A provisioned Moodle user id is recorded against the IMS **student** in
 * `lrn_user_mappings` (docs §3.3), which is what turns `enrollments.student_id`
 * into the `userid` an enrolment push has to send. Writing it anywhere else —
 * an IMS user id, or only in memory — leaves those rows undeliverable.
 */
final class UserProvisioningService
{
    /**
     * Provision a user from Moodle WS data.
     *
     * Called by the outbox worker after a Moodle `core_user_create_users`
     * or `core_user_update_users` response is received.
     *
     * @param  array<string, mixed>  $moodleUserData  The user data returned from Moodle WS
     */
    public function provisionFromMoodle(array $moodleUserData): LrnUserMapping
    {
        $moodleUserId = (int) ($moodleUserData['id'] ?? 0);
        $email = (string) ($moodleUserData['email'] ?? '');
        $firstName = (string) ($moodleUserData['firstname'] ?? '');
        $lastName = (string) ($moodleUserData['lastname'] ?? '');

        return DB::transaction(function () use ($moodleUserId, $email, $firstName, $lastName): LrnUserMapping {
            $user = $email === '' ? null : User::query()->where('email', $email)->first();
            $student = $this->studentFor($user, $email);
            $mapping = LrnUserMapping::byMoodleUserId($moodleUserId);

            if ($mapping !== null) {
                // A user provisioned before the student existed is linked now
                // that the student does; anything else keeps its row.
                if ($student !== null && $mapping->ims_student_id !== $student->id) {
                    return LrnUserMapping::recordForStudent($student->id, $moodleUserId, $student->branch_id);
                }

                $mapping->forceFill(['sync_status' => 'pending'])->save();

                return $mapping;
            }

            if ($user === null) {
                $user = User::create([
                    'name' => trim($firstName.' '.$lastName),
                    'email' => $email,
                    'password' => bcrypt(uniqid()), // OIDC only; never used for login
                    'status' => 'active',
                ]);
            }

            if ($student !== null) {
                return LrnUserMapping::recordForStudent($student->id, $moodleUserId, $student->branch_id);
            }

            // No student to key the row to yet. It still records the Moodle
            // account, so a later enrolment can be matched once the student
            // exists; an IMS user id in the student column would point at the
            // wrong table.
            return LrnUserMapping::create([
                'moodle_user_id' => $moodleUserId,
                'ims_student_id' => null,
                'branch_id' => $user->branch_id,
                'sync_status' => 'pending',
            ]);
        });
    }

    /**
     * Update a user from Moodle WS data (incremental update).
     *
     * Called when Moodle `core_user_update_users` returns updated fields.
     *
     * @param  array<string, mixed>  $moodleUserData
     */
    public function updateFromMoodle(array $moodleUserData): ?LrnUserMapping
    {
        $moodleUserId = (int) ($moodleUserData['id'] ?? 0);

        $mapping = LrnUserMapping::byMoodleUserId($moodleUserId);

        if ($mapping === null) {
            return null; // No mapping to update
        }

        $user = $this->imsUserFor($mapping);

        if ($user === null) {
            return null; // Orphaned mapping
        }

        if (isset($moodleUserData['firstname']) || isset($moodleUserData['lastname'])) {
            $user->name = trim(
                (string) ($moodleUserData['firstname'] ?? '').' '.(string) ($moodleUserData['lastname'] ?? ''),
            );
        }

        if (isset($moodleUserData['email'])) {
            $user->email = (string) $moodleUserData['email'];
        }

        if ($user->isDirty()) {
            $user->save();
        }

        // Idempotent: the mapping already reflects the latest Moodle state.
        $mapping->markSynced();

        return $mapping;
    }

    /**
     * Suspend a user when they are withdrawn from Moodle.
     *
     * Sets the account status so the IMS stops treating them as active; the
     * outbox worker revokes their Moodle enrolments separately (ADR-012).
     */
    public function suspendUser(int $moodleUserId): bool
    {
        $mapping = LrnUserMapping::byMoodleUserId($moodleUserId);

        if ($mapping === null) {
            return false; // No mapping found
        }

        $user = $this->imsUserFor($mapping);

        if ($user === null) {
            return false; // Orphaned mapping
        }

        $user->forceFill(['status' => 'suspended'])->save();

        // Mark mapping as failed (requires staff action to restore)
        $mapping->markFailed('user_suspended_in_moodle');

        return true;
    }

    /**
     * The student a Moodle user belongs to.
     *
     * The IMS user link is tried first (`students.user_id`), then the student's
     * own email, because the two records are created independently.
     */
    private function studentFor(?User $user, string $email): ?Student
    {
        if ($user !== null) {
            $student = Student::query()->where('user_id', $user->id)->first();

            if ($student !== null) {
                return $student;
            }
        }

        return $email === '' ? null : Student::query()->where('email', $email)->first();
    }

    /** The IMS user behind a mapping, through the student it is keyed to. */
    private function imsUserFor(LrnUserMapping $mapping): ?User
    {
        $studentId = $mapping->ims_student_id;

        if ($studentId === null) {
            return null;
        }

        $student = Student::query()->find($studentId);

        if ($student === null || $student->user_id === null) {
            return null;
        }

        return User::query()->find($student->user_id);
    }
}
