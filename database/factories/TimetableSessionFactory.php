<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Academics\Enums\SessionStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\TimetableSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TimetableSession> */
class TimetableSessionFactory extends Factory
{
    protected $model = TimetableSession::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'batch_id' => Batch::factory(),
            'sequence' => 1,
            'date' => now()->addWeek()->toDateString(),
            'starts_at' => '18:00:00',
            'ends_at' => '20:00:00',
            'room' => 'Room 1',
            'mode' => CourseMode::Physical,
            'topic' => null,
            'status' => SessionStatus::Scheduled,
        ];
    }
}
