<?php

declare(strict_types=1);

namespace Database\Factories\Modules\Finance\Models;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Invoice> */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $amount = fake()->numberBetween(100_000, 500_000) * 100;

        return [
            'number' => 'INV-'.fake()->unique()->numerify('######'),
            'enrollment_id' => Enrollment::factory(),
            'branch_id' => fn (array $attributes): int => Enrollment::query()->findOrFail($attributes['enrollment_id'])->branch_id,
            'issued_at' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'amount_paisa' => $amount,
            'status' => InvoiceStatus::Issued,
            'plan_key' => 'full',
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (): array => [
            'status' => InvoiceStatus::Draft,
            'number' => null,
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (): array => [
            'status' => InvoiceStatus::Paid,
        ]);
    }

    public function void(): static
    {
        return $this->state(fn (): array => [
            'status' => InvoiceStatus::Void,
        ]);
    }
}
