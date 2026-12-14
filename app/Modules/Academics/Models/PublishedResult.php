<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PublishedResult extends Model
{
    protected $fillable = ['enrollment_id', 'basis_points', 'grade', 'passed', 'boundaries', 'details', 'published_by'];

    protected $casts = ['details' => 'array', 'boundaries' => 'array', 'passed' => 'boolean', 'basis_points' => 'integer'];

    /** @return BelongsTo<Enrollment,$this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }
}
