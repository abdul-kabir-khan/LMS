<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Models\Discount;
use App\Modules\Finance\Models\FeeAssignment;
use App\Modules\Finance\Services\FinanceService;
use Illuminate\Database\Eloquent\Model;

/**
 * Approves a pending discount request and writes the agreed amount into the
 * enrollment's fee assignment so the invoice balance reflects it.
 */
final class ApproveDiscountAction
{
    public function __construct(
        private readonly FinanceService $finance,
    ) {}

    public function handle(Discount $discount, Model $approver): FeeAssignment
    {
        return $this->finance->approveDiscount($discount, $approver);
    }
}
