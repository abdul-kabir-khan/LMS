<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Platform\Models\Branch;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\GuardianService;
use Illuminate\Database\Seeder;

/**
 * A father for every seeded student and a mother for every third one, so the
 * "one primary guardian" path and shared-guardian linking are exercised by the
 * demo data. Idempotent: it stops once the branch has guardians.
 */
class GuardianSeeder extends Seeder
{
    public function run(): void
    {
        $branch = Branch::query()->orderBy('id')->first();

        if ($branch === null) {
            $this->command?->warn('No branch found; run SuperAdminSeeder first.');

            return;
        }

        $existing = Guardian::withoutBranchScope(
            // @allow-cross-branch: an idempotency check before seeding the branch
            fn (): bool => Guardian::query()->where('branch_id', $branch->id)->exists(),
        );

        if ($existing) {
            $this->command?->info('Guardians already seeded.');

            return;
        }

        $students = Student::withoutBranchScope(
            // @allow-cross-branch: seeding enumerates the branch's own students
            fn () => Student::query()->where('branch_id', $branch->id)->orderBy('student_no')->get(),
        );

        if ($students->isEmpty()) {
            $this->command?->warn('No students found; run StudentSeeder first.');

            return;
        }

        $service = app(GuardianService::class);
        $created = 0;

        foreach ($students as $index => $student) {
            $father = Guardian::query()->create([
                'branch_id' => $branch->id,
                'name' => 'Mr. '.$student->last_name,
                'relationship' => 'father',
                'phone' => sprintf('0321%07d', 2000000 + $index),
                'occupation' => 'Business owner',
            ]);

            $service->link($student, $father, primary: true);
            $created++;

            if ($index % 3 !== 0) {
                continue;
            }

            $mother = Guardian::query()->create([
                'branch_id' => $branch->id,
                'name' => 'Mrs. '.$student->last_name,
                'relationship' => 'mother',
                'phone' => sprintf('0333%07d', 3000000 + $index),
                'occupation' => 'Teacher',
            ]);

            $service->link($student, $mother);
            $created++;
        }

        $this->command?->info("Guardians: {$created} created and linked.");
    }
}
