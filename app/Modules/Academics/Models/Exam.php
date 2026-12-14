<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use App\Modules\Academics\Enums\ExamStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Exam extends Model
{
    protected $fillable = ['batch_id', 'title', 'type', 'exam_date', 'full_marks', 'weight_percent', 'status', 'submitted_by', 'submitted_at', 'revision'];

    protected $casts = ['status' => ExamStatus::class, 'exam_date' => 'date', 'submitted_at' => 'datetime', 'full_marks' => 'integer', 'weight_percent' => 'integer', 'revision' => 'integer'];

    /** @return HasMany<MarkEntry,$this> */
    public function marks(): HasMany
    {
        return $this->hasMany(MarkEntry::class);
    }
}
