<?php

declare(strict_types=1);

namespace App\Modules\Finance\Relations;

use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Refund;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @extends HasMany<Refund, Payment> */
class RefundsRelation extends HasMany
{
    public function addConstraints(): void
    {
        if (static::$constraints) {
            $this->query->whereIn($this->foreignKey, function ($query): void {
                $query->select('id')
                    ->from('payments')
                    ->whereColumn('invoice_id', $this->parent->getTable().'.id');
            });
        }
    }
}
