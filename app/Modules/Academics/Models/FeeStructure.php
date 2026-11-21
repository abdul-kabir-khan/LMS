<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use App\Support\Money;
use Carbon\CarbonInterface;
use Database\Factories\FeeStructureFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A versioned price for a course. Rows are immutable by convention: a change
 * creates the next version so historical invoices keep pointing at the price
 * they were raised with (ADR-013).
 *
 * @property int $id
 * @property int $course_id
 * @property int $version
 * @property int $total_paisa
 * @property list<array{name: string, amount_paisa: int}>|null $components
 * @property Carbon $effective_from
 */
class FeeStructure extends Model
{
    /** @use HasFactory<FeeStructureFactory> */
    use HasFactory;

    protected $table = 'fee_structures';

    /** @var list<string> */
    protected $fillable = [
        'course_id',
        'version',
        'total_paisa',
        'components',
        'effective_from',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'total_paisa' => 'integer',
            'components' => 'array',
            'effective_from' => 'date',
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function total(): Money
    {
        return Money::fromPaisa($this->total_paisa);
    }

    /**
     * The price version in force for a course on a given day: the highest
     * version whose `effective_from` has already arrived. Null means the course
     * has never been priced, which leaves the enrollment without a locked fee.
     */
    public static function inForceFor(int $courseId, CarbonInterface $at): ?self
    {
        // effective_from is stored by the `date` cast as a full-day Carbon string
        // (e.g. "2026-11-21 00:00:00" on SQLite), so compare against the
        // at value as a datetime so a structure effective today is in force now.
        return static::query()
            ->where('course_id', $courseId)
            ->where('effective_from', '<=', $at->toDateTimeString())
            ->orderByDesc('version')
            ->first();
    }

    /**
     * The next version number for a course. Versions are per course and start
     * at 1, so a price change appends rather than overwrites.
     */
    public static function nextVersionFor(int $courseId): int
    {
        return 1 + (int) static::query()->where('course_id', $courseId)->max('version');
    }

    /** Sum of the declared components, so a mismatch can be caught before saving. */
    public function componentsTotal(): Money
    {
        $paisa = 0;

        foreach ($this->components ?? [] as $component) {
            $paisa += (int) $component['amount_paisa'];
        }

        return Money::fromPaisa($paisa);
    }

    public static function newFactory(): FeeStructureFactory
    {
        return FeeStructureFactory::new();
    }
}
