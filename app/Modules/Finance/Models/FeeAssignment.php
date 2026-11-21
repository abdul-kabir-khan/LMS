<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Platform\Concerns\BelongsToBranch;
use App\Support\Money;
use Database\Factories\Modules\Finance\Models\FeeAssignmentFactory;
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
    use BelongsToBranch, HasFactory;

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

    public static function newFactory(): FeeAssignmentFactory
    {
        return FeeAssignmentFactory::new();
    }
}
