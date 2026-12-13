<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use App\Modules\Academics\Enums\AttendanceStatus;
use App\Modules\Platform\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $enrollment_id
 * @property int $session_id
 * @property int $revision
 * @property AttendanceStatus $status
 */
final class AttendanceRecord extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id', 'enrollment_id', 'session_id', 'status', 'marked_by', 'marked_at', 'revision',
    ];

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['status' => AttendanceStatus::class, 'marked_at' => 'datetime', 'revision' => 'integer'];
    }

    /** @return BelongsTo<TimetableSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(TimetableSession::class, 'session_id');
    }
}
