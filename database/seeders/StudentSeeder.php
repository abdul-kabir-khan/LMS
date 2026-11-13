<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Platform\Models\Branch;
use App\Modules\Students\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;

/**
 * Demo students for the launch branch, enrolled round-robin into the seeded
 * batches. Idempotent: it does nothing once the branch has students.
 */
class StudentSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string, 2: string}> */
    private const STUDENTS = [
        ['Ayesha', 'Siddiqui', 'female'],
        ['Bilal', 'Ahmed', 'male'],
        ['Fatima', 'Noor', 'female'],
        ['Hamza', 'Iqbal', 'male'],
        ['Zainab', 'Raza', 'female'],
        ['Usman', 'Tariq', 'male'],
        ['Mariam', 'Yousaf', 'female'],
        ['Saad', 'Mehmood', 'male'],
        ['Hina', 'Shahid', 'female'],
        ['Imran', 'Baig', 'male'],
        ['Rabia', 'Anwar', 'female'],
        ['Danish', 'Ali', 'male'],
    ];

    public function run(): void
    {
        $branch = Branch::query()->orderBy('id')->first();

        if ($branch === null) {
            $this->command?->warn('No branch found; run SuperAdminSeeder first.');

            return;
        }

        $existing = Student::withoutBranchScope(
            // @allow-cross-branch: an idempotency check before seeding the branch
            fn (): int => Student::query()->where('branch_id', $branch->id)->count(),
        );

        if ($existing > 0) {
            $this->command?->info('Students already seeded.');

            return;
        }

        $batches = Batch::withoutBranchScope(
            // @allow-cross-branch: seeding enumerates the branch's own batches
            fn () => Batch::query()->where('branch_id', $branch->id)->orderBy('id')->get(),
        );

        $service = app(EnrollmentService::class);
        $enrolled = 0;

        foreach (self::STUDENTS as $index => [$firstName, $lastName, $gender]) {
            $student = Student::query()->create([
                'branch_id' => $branch->id,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'gender' => $gender,
                'phone' => sprintf('0300%07d', 1000000 + $index),
                'admitted_at' => CarbonImmutable::now()->subDays(60 - $index)->toDateString(),
            ]);

            if ($batches->isEmpty()) {
                continue;
            }

            $batch = $batches[$index % $batches->count()];

            try {
                $service->enroll($student, $batch);
                $enrolled++;
            } catch (ValidationException) {
                // A full or closed batch is not a seeding failure; the student
                // still exists and can be enrolled by staff later.
            }
        }

        $this->command?->info('Students: '.count(self::STUDENTS)." created, {$enrolled} enrolled.");
    }
}
