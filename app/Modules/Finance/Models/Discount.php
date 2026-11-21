<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Finance\Enums\DiscountStatus;
use App\Modules\Finance\Enums\DiscountType;
use App\Modules\Platform\Models\User;
use Database\Factories\Modules\Finance\Models\DiscountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A discount or scholarship request against an enrollment (DATA_MODEL.md §3.5).
 *
 * Status is decided by an approver with `finance.discount.approve`. The approved
 * amount is copied into the fee assignment as `discount_paisa` — it is stored,
 * not recomputed from the request later (ADR-011).
 */
class Discount extends Model
{
    /** @use HasFactory<DiscountFactory> */
    use HasFactory;

    protected $table = 'discounts';

    /** @var list<string> */
    protected $fillable = [
        'enrollment_id',
        'type',
        'value_paisa',
        'reason',
        'status',
        'requested_by',
        'approved_by',
        'rejection_note',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'value_paisa' => 'integer',
            'type' => DiscountType::class,
            'status' => DiscountStatus::class,
        ];
    }

    /** @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function amount(): int
    {
        return $this->value_paisa;
    }

    public function isFixed(): bool
    {
        return $this->type === DiscountType::Fixed;
    }

    public function isPercent(): bool
    {
        return $this->type === DiscountType::Percent;
    }

    /** A pending request that can still be approved or rejected. */
    public function isPending(): bool
    {
        return $this->status === DiscountStatus::Pending;
    }

    public static function newFactory(): DiscountFactory
    {
        return DiscountFactory::new();
    }
}
