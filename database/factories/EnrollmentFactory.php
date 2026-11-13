<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Enrollment> */
class EnrollmentFactory extends Factory
{
    protected $model = Enrollment::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            // Order matters: the branch is derived from the batch below.
            'batch_id' => Batch::factory(),
            'student_id' => Student::factory(),
            'branch_id' => fn (array $attributes): int => Batch::query()->findOrFail($attributes['batch_id'])->branch_id,
            'enrolled_at' => now()->toDateString(),
            'status' => EnrollmentStatus::Active,
            'lms_enrollment_id' => null,
            'lms_user_id' => null,
            'lms_synced_at' => null,
        ];
    }

    public function withdrawn(): static
    {
        return $this->state(fn (): array => ['status' => EnrollmentStatus::Withdrawn]);
    }
}
