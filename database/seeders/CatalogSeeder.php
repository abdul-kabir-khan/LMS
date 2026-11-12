<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Academics\Models\Program;
use App\Modules\Platform\Models\Branch;
use App\Support\Money;
use Illuminate\Database\Seeder;

/**
 * Demo catalog: three programs and six courses for the launch branch, each with
 * a first fee-structure version. Idempotent so it can run repeatedly in dev.
 */
class CatalogSeeder extends Seeder
{
    /** @var array<string, array{name: string, months: int, description: string}> */
    private const PROGRAMS = [
        'IT' => [
            'name' => 'Information Technology',
            'months' => 12,
            'description' => 'Hardware, networking, programming and workplace IT support.',
        ],
        'BUS' => [
            'name' => 'Business Applications',
            'months' => 6,
            'description' => 'Office productivity and accounting software for office roles.',
        ],
        'DES' => [
            'name' => 'Digital Design',
            'months' => 9,
            'description' => 'Graphic design, layout and digital media production.',
        ],
    ];

    /**
     * @var list<array{code: string, name: string, program: string, mode: CourseMode, weeks: int, sessions: int, fee: string, published: bool, level: string}>
     */
    private const COURSES = [
        ['code' => 'DIT-101', 'name' => 'Diploma in Information Technology', 'program' => 'IT', 'mode' => CourseMode::Physical, 'weeks' => 24, 'sessions' => 48, 'fee' => '45000', 'published' => true, 'level' => 'beginner'],
        ['code' => 'WEB-201', 'name' => 'Web Development Fundamentals', 'program' => 'IT', 'mode' => CourseMode::Hybrid, 'weeks' => 12, 'sessions' => 24, 'fee' => '35000', 'published' => true, 'level' => 'intermediate'],
        ['code' => 'NET-201', 'name' => 'Network Administration', 'program' => 'IT', 'mode' => CourseMode::Hybrid, 'weeks' => 16, 'sessions' => 32, 'fee' => '40000', 'published' => false, 'level' => 'advanced'],
        ['code' => 'ACC-101', 'name' => 'Computerised Accounting', 'program' => 'BUS', 'mode' => CourseMode::Physical, 'weeks' => 10, 'sessions' => 20, 'fee' => '25000', 'published' => true, 'level' => 'beginner'],
        ['code' => 'MSF-101', 'name' => 'Microsoft Office Specialist', 'program' => 'BUS', 'mode' => CourseMode::Physical, 'weeks' => 8, 'sessions' => 16, 'fee' => '18000', 'published' => true, 'level' => 'beginner'],
        ['code' => 'GRD-101', 'name' => 'Graphic Design Essentials', 'program' => 'DES', 'mode' => CourseMode::Online, 'weeks' => 8, 'sessions' => 16, 'fee' => '30000', 'published' => false, 'level' => 'beginner'],
    ];

    public function run(): void
    {
        $branch = Branch::query()->orderBy('id')->first();

        if ($branch === null) {
            $this->command?->warn('No branch found; run SuperAdminSeeder first.');

            return;
        }

        $programs = [];

        foreach (self::PROGRAMS as $code => $attributes) {
            $programs[$code] = Program::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name' => $attributes['name'],
                    'description' => $attributes['description'],
                    'duration_months' => $attributes['months'],
                    'is_active' => true,
                ],
            );
        }

        foreach (self::COURSES as $definition) {
            $course = Course::withoutBranchScope(fn () => Course::query()->firstOrCreate(
                ['branch_id' => $branch->id, 'code' => $definition['code']],
                [
                    'program_id' => $programs[$definition['program']]->id,
                    'name' => $definition['name'],
                    'slug' => strtolower($definition['code']),
                    'level' => $definition['level'],
                    'mode' => $definition['mode'],
                    'duration_weeks' => $definition['weeks'],
                    'sessions_count' => $definition['sessions'],
                    'fee_total_paisa' => Money::fromRupees($definition['fee'])->toPaisa(),
                    'is_published' => $definition['published'],
                ],
            ));

            if ($course->feeStructures()->doesntExist()) {
                $this->seedFeeStructure($course);
            }
        }

        $this->command?->info('Catalog: '.count(self::PROGRAMS).' programs, '.count(self::COURSES).' courses.');
    }

    private function seedFeeStructure(Course $course): void
    {
        $admission = Money::fromRupees('2000');
        $tuition = $course->feeTotal()->subtract($admission);

        FeeStructure::query()->create([
            'course_id' => $course->id,
            'version' => 1,
            'total_paisa' => $course->fee_total_paisa,
            'components' => [
                ['name' => 'Tuition', 'amount_paisa' => $tuition->toPaisa()],
                ['name' => 'Admission', 'amount_paisa' => $admission->toPaisa()],
            ],
            'effective_from' => now()->startOfMonth()->toDateString(),
        ]);
    }
}
