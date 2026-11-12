<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\FeeStructure;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FeeStructure> */
class FeeStructureFactory extends Factory
{
    protected $model = FeeStructure::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $tuition = fake()->numberBetween(20_000, 300_000) * 100;
        $admission = 5_000 * 100;

        return [
            'course_id' => Course::factory(),
            'version' => 1,
            'total_paisa' => $tuition + $admission,
            'components' => [
                ['name' => 'tuition', 'amount_paisa' => $tuition],
                ['name' => 'admission', 'amount_paisa' => $admission],
            ],
            'effective_from' => now()->startOfMonth()->toDateString(),
        ];
    }
}
