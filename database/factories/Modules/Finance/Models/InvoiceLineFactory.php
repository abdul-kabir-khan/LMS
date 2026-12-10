<?php

declare(strict_types=1);

namespace Database\Factories\Modules\Finance\Models;

use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\InvoiceLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InvoiceLine> */
class InvoiceLineFactory extends Factory
{
    protected $model = InvoiceLine::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $unit = fake()->numberBetween(10_000, 200_000) * 100;
        $quantity = fake()->numberBetween(1, 3);

        return [
            'invoice_id' => Invoice::factory(),
            'description' => fake()->sentence(),
            'quantity' => $quantity,
            'unit_paisa' => $unit,
            'total_paisa' => $unit * $quantity,
        ];
    }
}
