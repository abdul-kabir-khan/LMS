<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Platform\Models\Branch;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Student> */
class StudentFactory extends Factory
{
    protected $model = Student::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'student_no' => 'STU-'.fake()->unique()->numerify('######'),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'dob' => fake()->dateTimeBetween('-40 years', '-15 years')->format('Y-m-d'),
            'gender' => fake()->randomElement(['male', 'female', 'other']),
            'phone' => fake()->numerify('03#########'),
            'email' => null,
            'cnic' => fake()->numerify('#####-#######-#'),
            'address' => fake()->address(),
            'status' => StudentStatus::Active,
            'admitted_at' => now()->toDateString(),
        ];
    }

    public function onHold(): static
    {
        return $this->state(fn (): array => ['status' => StudentStatus::OnHold]);
    }

    public function withdrawn(): static
    {
        return $this->state(fn (): array => ['status' => StudentStatus::Withdrawn]);
    }
}
