<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Models\Discount;
use App\Modules\Finance\Services\FinanceService;
use Illuminate\Database\Eloquent\Model;

/**
 * Rejects a pending discount request with a note.
 */
final class RejectDiscountAction
{
    public function __construct(
        private readonly FinanceService $finance,
    ) {}

    public function handle(Discount $discount, Model $actor, string $note = ''): void
    {
        $this->finance->rejectDiscount($discount, $actor, $note);
    }
}
