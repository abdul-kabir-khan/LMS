<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Program;
use App\Modules\Platform\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Course> */
class CourseFactory extends Factory
{
    protected $model = Course::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(3, true));
        $suffix = Str::upper(Str::random(4));

        return [
            'program_id' => Program::factory(),
            'branch_id' => Branch::factory(),
            'code' => 'CRS-'.$suffix,
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower($suffix),
            'level' => fake()->randomElement(['beginner', 'intermediate', 'advanced']),
            'mode' => fake()->randomElement(CourseMode::cases()),
            'duration_weeks' => fake()->numberBetween(4, 52),
            'sessions_count' => fake()->numberBetween(8, 96),
            'syllabus' => fake()->paragraph(),
            'fee_total_paisa' => fake()->numberBetween(10_000, 500_000) * 100,
            'is_published' => false,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (): array => ['is_published' => true]);
    }

    public function forProgram(Program $program): static
    {
        return $this->state(fn (): array => ['program_id' => $program->id]);
    }
}
