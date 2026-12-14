<?php

declare(strict_types=1);

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Maps a Moodle user (by idnumber) to an IMS Student.
 * The `idnumber` on the Moodle user record is set to `ims-student-{student_id}`.
 * This table tracks the reverse lookup: Moodle user id → IMS student.
 *
 * @property int $id
 * @property int $moodle_user_id
 * @property int|null $ims_student_id
 * @property int|null $branch_id
 * @property string $sync_status
 * @property Carbon|null $last_sync_at
 */
final class LrnUserMapping extends Model
{
    protected $table = 'lrn_user_mappings';

    protected $fillable = [
        'moodle_user_id',
        'ims_student_id',
        'branch_id',
        'sync_status',
        'last_sync_at',
    ];

    protected $casts = [
        'last_sync_at' => 'datetime',
        'sync_status' => 'string',
    ];

    /** Unique index: one IMS student per Moodle user. */
    public const UNIQUE_IDX = 'lrn_user_mappings_moodle_user_id_unique';

    /** Find by Moodle user id (the primary lookup). */
    public static function byMoodleUserId(int $moodleUserId): ?self
    {
        return self::query()->where('moodle_user_id', $moodleUserId)->first();
    }

    /** Find by IMS student id. */
    public static function byImsStudentId(int $imsStudentId): ?self
    {
        return self::query()->where('ims_student_id', $imsStudentId)->first();
    }

    /**
     * Record that an IMS student is a given Moodle user.
     *
     * This is the write side of the lookup the outbox handlers do: provisioning
     * learns the Moodle user id, and an enrolment push reads it back to get the
     * `userid` that `enrol_manual_enrol_users` needs (docs §3.3). Idempotent, so
     * a re-provisioned user updates the row instead of adding a second one.
     */
    public static function recordForStudent(int $imsStudentId, int $moodleUserId, ?int $branchId = null): self
    {
        $mapping = self::byMoodleUserId($moodleUserId) ?? self::byImsStudentId($imsStudentId);

        if ($mapping === null) {
            return self::create([
                'moodle_user_id' => $moodleUserId,
                'ims_student_id' => $imsStudentId,
                'branch_id' => $branchId,
                'sync_status' => 'pending',
            ]);
        }

        if ($mapping->ims_student_id !== $imsStudentId || $mapping->moodle_user_id !== $moodleUserId) {
            throw new \LogicException('A linked Moodle identity cannot be reassigned automatically.');
        }
        $mapping->forceFill([
            'moodle_user_id' => $moodleUserId,
            'ims_student_id' => $imsStudentId,
            'branch_id' => $branchId ?? $mapping->branch_id,
            'sync_status' => 'pending',
        ])->save();

        return $mapping;
    }

    public function isSynced(): bool
    {
        return $this->sync_status === 'succeeded';
    }

    public function markSynced(): void
    {
        $this->forceFill([
            'sync_status' => 'succeeded',
            'last_sync_at' => now(),
        ])->save();
    }
}
