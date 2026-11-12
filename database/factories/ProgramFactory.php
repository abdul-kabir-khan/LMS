<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Academics\Models\Program;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Program> */
class ProgramFactory extends Factory
{
    protected $model = Program::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(2, true));

        return [
            'code' => Str::upper(Str::slug($name, '')),
            'name' => $name,
            'description' => fake()->sentence(12),
            'duration_months' => fake()->randomElement([6, 12, 18, 24]),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
