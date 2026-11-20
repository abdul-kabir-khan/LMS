<?php

declare(strict_types=1);

namespace Database\Factories\Modules\Admissions\Models;

use App\Modules\Academics\Models\Course;
use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Models\Application;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Application>
 */
class ApplicationFactory extends Factory
{
    protected $model = Application::class;

    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory()->create(['is_active' => true])->id,
            'applicant_user_id' => User::factory(),
            'course_id' => Course::factory()->create(['is_published' => true])->id,
            'status' => ApplicationStatus::Draft,
            'submitted_at' => null,
            'source' => 'manual',
            'assigned_officer_id' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => ApplicationStatus::Approved,
            'submitted_at' => now(),
        ]);
    }
}
