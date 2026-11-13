<?php

declare(strict_types=1);

namespace App\Modules\Students\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * The student ↔ guardian link. Typed so `is_primary` is a known property rather
 * than untyped pivot magic.
 *
 * @property int $student_id
 * @property int $guardian_id
 * @property bool $is_primary
 */
class StudentGuardian extends Pivot
{
    protected $table = 'student_guardians';

    public $incrementing = true;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }
}
