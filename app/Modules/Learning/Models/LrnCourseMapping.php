<?php

declare(strict_types=1);

namespace App\Modules\Learning\Models;

use App\Modules\Platform\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Maps a Moodle course to an IMS course (fee structure).
 * Ensures one-to-one correspondence: each IMS course (via fee structure)
 * has at most one Moodle course, and vice‑versa.
 * Used by the sync job to push/pull enrollment and progress data.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $ims_fee_structure_id
 * @property string|null $moodle_course_id
 * @property string|null $moodle_category_code
 * @property string $sync_status
 * @property Carbon|null $last_sync_at
 * @property string|null $reason
 */
final class LrnCourseMapping extends Model
{
    use BelongsToBranch;

    protected $table = 'lrn_course_mappings';

    protected $fillable = [
        'branch_id',
        'ims_fee_structure_id',
        'moodle_course_id',
        'moodle_category_code',
        'sync_status',
        'last_sync_at',
        'reason',
    ];

    protected $casts = [
        'last_sync_at' => 'datetime',
        'sync_status' => 'string',
    ];

    /** Unique index: one Moodle course per IMS fee structure + branch. */
    public const UNIQUE_IDX = 'lrn_course_mappings_branch_ims_course_unique';

    public function isSynced(): bool
    {
        return $this->sync_status === 'succeeded';
    }

    public function markSynced(): void
    {
        $this->forceFill([
            'sync_status' => 'succeeded',
            'reason' => null,
            'last_sync_at' => now(),
        ])->save();
    }

    public function markFailed(string $reason): void
    {
        $this->forceFill([
            'sync_status' => 'failed',
            'reason' => $reason,
            'last_sync_at' => now(),
        ])->save();
    }
}
