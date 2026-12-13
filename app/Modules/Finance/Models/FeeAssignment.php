<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Finance\Support\InstallmentSchedule;
use App\Support\Money;
use Database\Factories\Modules\Finance\Models\FeeAssignmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The finance snapshot attached to an enrollment: the fee structure version in
 * force at enrollment, the agreed base, any approved discount, and the payable
 * amount the invoice is built from (DATA_MODEL.md §3.5).
 *
 * Stored values are the source of truth; the invoice is derived from them and
 * never the other way around (ADR-011, ADR-013).
 */
class FeeAssignment extends Model
{
    /** @use HasFactory<FeeAssignmentFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        // fee_assignments inherits branch ownership from its enrollment.
        static::addGlobalScope('enrollment_branch', fn (Builder $query) => $query->whereHas('enrollment'));
    }

    protected $table = 'fee_assignments';

    /** @var list<string> */
    protected $fillable = [
        'enrollment_id',
        'fee_structure_id',
        'base_paisa',
        'discount_paisa',
        'payable_paisa',
        'plan',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'base_paisa' => 'integer',
            'discount_paisa' => 'integer',
            'payable_paisa' => 'integer',
            'plan' => 'array',
        ];
    }

    /** @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /** @return BelongsTo<FeeStructure, $this> */
    public function feeStructure(): BelongsTo
    {
        return $this->belongsTo(FeeStructure::class);
    }

    /** @return HasOne<Invoice, $this> */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function base(): Money
    {
        return Money::fromPaisa($this->base_paisa);
    }

    public function discount(): Money
    {
        return Money::fromPaisa($this->discount_paisa);
    }

    public function payable(): Money
    {
        return Money::fromPaisa($this->payable_paisa);
    }

    public function hasDiscount(): bool
    {
        return $this->discount_paisa > 0;
    }

    /**
     * How many installments the agreed plan splits the payable into.
     *
     * The plan is persisted on the assignment when the invoice is issued, so a
     * later regeneration reproduces the same schedule instead of inventing a new
     * one from the current default.
     */
    public function installmentCount(): int
    {
        $count = (int) ($this->plan['installments'] ?? 1);

        return $count > 0 ? $count : 1;
    }

    public function intervalDays(): int
    {
        $days = (int) ($this->plan['interval_days'] ?? InstallmentSchedule::DEFAULT_INTERVAL_DAYS);

        return $days > 0 ? $days : InstallmentSchedule::DEFAULT_INTERVAL_DAYS;
    }

    /**
     * The plan json for a chosen schedule, keeping the plan key that names it.
     *
     * @return array<string, mixed>
     */
    public function planWith(int $installmentCount, int $intervalDays = InstallmentSchedule::DEFAULT_INTERVAL_DAYS): array
    {
        return array_merge($this->plan ?? [], [
            'key' => $this->plan['key'] ?? 'full',
            'installments' => $installmentCount,
            'interval_days' => $intervalDays,
        ]);
    }

    public static function newFactory(): FeeAssignmentFactory
    {
        return FeeAssignmentFactory::new();
    }
}
