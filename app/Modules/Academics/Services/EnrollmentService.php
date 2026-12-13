<?php

declare(strict_types=1);

namespace App\Modules\Academics\Services;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Admissions\Models\Application;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enrolling a student is the one place that decides whether a seat exists.
 *
 * Every check runs against a locked batch row, so two staff members enrolling
 * the last seat at the same moment cannot both succeed. Failures are field-level
 * validation errors, not database exceptions.
 *
 * The price is locked here, once, at the same moment the seat is taken: the
 * enrollment keeps the fee-structure version in force that day and its total, so
 * a later version can never rewrite an agreed fee (ADR-013).
 */
final class EnrollmentService
{
    public function enroll(
        Student $student,
        Batch $batch,
        ?CarbonInterface $enrolledAt = null,
        ?Application $application = null,
    ): Enrollment {
        return DB::transaction(function () use ($student, $batch, $enrolledAt, $application): Enrollment {
            /** @var Batch $locked */
            $locked = Batch::withoutBranchScope(
                // @allow-cross-branch: the lock is taken by primary key; the branch is compared below
                fn (): Batch => Batch::query()
                    ->whereKey($batch->getKey())
                    ->lockForUpdate()
                    ->firstOrFail(),
            );

            $this->assertEnrollable($student, $locked, $application);

            $enrolledAt ??= now();
            $fee = FeeStructure::inForceFor((int) $locked->course_id, $enrolledAt);

            try {
                return $locked->enrollments()->create([
                    'branch_id' => $locked->branch_id,
                    'student_id' => $student->getKey(),
                    'application_id' => $application?->getKey(),
                    'fee_structure_id' => $fee?->getKey(),
                    'fee_paisa' => $fee?->total_paisa,
                    'enrolled_at' => $enrolledAt->toDateString(),
                    'status' => EnrollmentStatus::Active,
                ]);
            } catch (QueryException $exception) {
                if (! $this->isDuplicateKey($exception)) {
                    throw $exception;
                }

                // A concurrent request won the race; the unique index is the guard.
                throw ValidationException::withMessages([
                    'student_id' => __('academics.enrollment.already_enrolled'),
                ]);
            }
        });
    }

    private function assertEnrollable(Student $student, Batch $batch, ?Application $application): void
    {
        if ($student->branch_id !== $batch->branch_id) {
            throw ValidationException::withMessages([
                'student_id' => __('academics.enrollment.cross_branch'),
            ]);
        }

        if (! $batch->branch?->is_active || ! in_array($batch->status, [BatchStatus::Planned, BatchStatus::Active], true)) {
            throw ValidationException::withMessages([
                'batch_id' => __('academics.enrollment.batch_closed'),
            ]);
        }

        if ($student->status !== StudentStatus::Active) {
            throw ValidationException::withMessages([
                'student_id' => __('academics.enrollment.student_not_active'),
            ]);
        }

        $alreadyEnrolled = Enrollment::withoutBranchScope(
            // @allow-cross-branch: the pair (student, batch) is the identity being checked
            fn (): bool => Enrollment::query()
                ->where('student_id', $student->getKey())
                ->where('batch_id', $batch->getKey())
                ->exists(),
        );

        if ($alreadyEnrolled) {
            throw ValidationException::withMessages([
                'student_id' => __('academics.enrollment.already_enrolled'),
            ]);
        }

        if (! $batch->hasSeats($application?->id)) {
            throw ValidationException::withMessages([
                'batch_id' => __('academics.enrollment.batch_full'),
            ]);
        }
    }

    private function isDuplicateKey(QueryException $exception): bool
    {
        return $exception->getCode() === '23505'
            || str_contains(strtolower($exception->getMessage()), 'unique');
    }
}
