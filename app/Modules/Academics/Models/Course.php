<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Platform\Concerns\BelongsToBranch;
use App\Support\Money;
use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A course is what a branch offers. It is branch-scoped, and `code`/`slug` are
 * unique per branch so two campuses can run the same code independently.
 *
 * @property int $id
 * @property int $program_id
 * @property int $branch_id
 * @property string $code
 * @property string $name
 * @property string $slug
 * @property string|null $level
 * @property CourseMode $mode
 * @property int $duration_weeks
 * @property int $sessions_count
 * @property string|null $syllabus
 * @property int $fee_total_paisa
 * @property bool $is_published
 */
class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use BelongsToBranch, HasFactory, SoftDeletes;

    protected $table = 'courses';

    /** @var list<string> */
    protected $fillable = [
        'program_id',
        'branch_id',
        'code',
        'name',
        'slug',
        'level',
        'mode',
        'duration_weeks',
        'sessions_count',
        'syllabus',
        'fee_total_paisa',
        'is_published',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'mode' => CourseMode::class,
            'duration_weeks' => 'integer',
            'sessions_count' => 'integer',
            'fee_total_paisa' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    /** @return BelongsTo<Program, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /** @return HasMany<FeeStructure, $this> */
    public function feeStructures(): HasMany
    {
        return $this->hasMany(FeeStructure::class)->orderByDesc('version');
    }

    /**
     * Money never travels as a float: the catalog price is exposed as a value
     * object built from the stored paisa.
     */
    public function feeTotal(): Money
    {
        return Money::fromPaisa($this->fee_total_paisa);
    }

    public static function newFactory(): CourseFactory
    {
        return CourseFactory::new();
    }
}
