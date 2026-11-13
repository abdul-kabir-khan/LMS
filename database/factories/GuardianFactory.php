<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Platform\Models\Branch;
use App\Modules\Students\Models\Guardian;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Guardian> */
class GuardianFactory extends Factory
{
    protected $model = Guardian::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'name' => fake()->name(),
            'relationship' => fake()->randomElement(['father', 'mother', 'guardian', 'sibling', 'other']),
            'phone' => fake()->numerify('03#########'),
            'email' => null,
            'cnic' => fake()->numerify('#####-#######-#'),
            'occupation' => fake()->jobTitle(),
        ];
    }
}
