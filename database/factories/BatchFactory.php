<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Platform\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Batch> */
class BatchFactory extends Factory
{
    protected $model = Batch::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'branch_id' => Branch::factory(),
            'code' => 'B-'.Str::upper(Str::random(5)),
            'start_date' => now()->addWeek()->toDateString(),
            'end_date' => null,
            'capacity' => 20,
            'mode' => CourseMode::Physical,
            'instructor_id' => null,
            'room' => 'Room '.fake()->numberBetween(1, 12),
            'status' => BatchStatus::Planned,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (): array => ['status' => BatchStatus::Active]);
    }
}
