<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Platform\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $code = strtoupper(fake()->unique()->bothify('BR##'));

        return [
            'code' => $code,
            'name' => fake()->city().' Campus',
            'address' => fake()->address(),
            'phone' => fake()->numerify('03#########'),
            'email' => strtolower($code).'@example.test',
            'timezone' => 'Asia/Karachi',
            'currency' => 'PKR',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
