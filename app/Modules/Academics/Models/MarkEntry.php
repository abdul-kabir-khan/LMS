<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use Illuminate\Database\Eloquent\Model;

final class MarkEntry extends Model
{
    protected $table = 'exam_results';

    protected $fillable = ['exam_id', 'enrollment_id', 'score', 'absent', 'entered_by'];

    protected $casts = ['score' => 'integer', 'absent' => 'boolean'];
}
