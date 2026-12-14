<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

final class Certificate extends Model
{
    protected $fillable = ['serial', 'enrollment_id', 'published_result_id', 'issued_by', 'issued_at', 'supersedes_id', 'student_name', 'course_name', 'template_version'];

    protected $casts = ['issued_at' => 'datetime', 'revoked_at' => 'datetime'];

    protected static function booted(): void
    {
        self::updating(function (self $item): void {
            if ($item->getRawOriginal('revoked_at') !== null || ! $item->revoked_at || ! $item->revoked_by || blank($item->revoked_reason)
                || array_diff(array_keys($item->getDirty()), ['revoked_at', 'revoked_by', 'revoked_reason', 'updated_at'])) {
                throw new LogicException('Issued credentials are immutable.');
            }
        });
        self::deleting(fn () => throw new LogicException('Revoke issued credentials instead.'));
    }

    /** @return BelongsTo<Enrollment,$this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }
}
