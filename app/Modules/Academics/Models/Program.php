<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use Database\Factories\ProgramFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A program is the institute-wide grouping courses belong to (DATA_MODEL.md).
 * It is deliberately not branch-scoped: the catalog is shared, and a branch
 * decides which courses it offers.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property int $duration_months
 * @property bool $is_active
 */
class Program extends Model
{
    /** @use HasFactory<ProgramFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'programs';

    /** @var list<string> */
    protected $fillable = [
        'code',
        'name',
        'description',
        'duration_months',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'duration_months' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Course, $this> */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    public static function newFactory(): ProgramFactory
    {
        return ProgramFactory::new();
    }
}
