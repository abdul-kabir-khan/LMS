<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Services\SessionScheduler;
use App\Modules\Platform\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * One upcoming batch per published course, each with its weekly timetable
 * already generated. Idempotent: existing batches keep their sessions.
 */
class BatchSeeder extends Seeder
{
    public function run(): void
    {
        $branch = Branch::query()->orderBy('id')->first();

        if ($branch === null) {
            $this->command?->warn('No branch found; run SuperAdminSeeder first.');

            return;
        }

        $courses = Course::withoutBranchScope(fn () => Course::query()
            ->where('branch_id', $branch->id)
            ->where('is_published', true)
            ->orderBy('code')
            ->get());

        if ($courses->isEmpty()) {
            $this->command?->warn('No published courses found; run CatalogSeeder first.');

            return;
        }

        $scheduler = app(SessionScheduler::class);
        $nextMonday = CarbonImmutable::now()->next(CarbonImmutable::MONDAY);
        $created = 0;

        foreach ($courses as $offset => $course) {
            $code = $course->code.'-01';

            $batch = Batch::withoutBranchScope(fn () => Batch::query()->firstOrCreate(
                ['branch_id' => $branch->id, 'code' => $code],
                [
                    'course_id' => $course->id,
                    'start_date' => $nextMonday->addWeeks($offset)->toDateString(),
                    'capacity' => 20,
                    'mode' => $course->mode,
                    'room' => 'Room '.($offset + 1),
                    'status' => BatchStatus::Planned,
                ],
            ));

            if ($batch->timetableSessions()->doesntExist()) {
                $scheduler->generateWeekly(
                    $batch,
                    CarbonImmutable::parse($batch->start_date->toDateString()),
                    $offset % 2 === 0 ? '09:00' : '18:00',
                    120,
                );

                $created++;
            }
        }

        $this->command?->info("Batches: {$created} created with timetables.");
    }
}
