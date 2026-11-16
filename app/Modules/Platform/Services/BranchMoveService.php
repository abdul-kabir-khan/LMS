<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector as ConcurrencyErrorDetectorContract;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a record between branches — the one operation the edit forms deliberately
 * cannot do.
 *
 * Only a super administrator may move: the branch is a record's ownership, and a
 * move changes who can see it. Every move is audited by the model observers with
 * a before/after branch_id.
 *
 * A course owns its batches, so it may be moved together with them. That is only
 * allowed while none of those batches has enrolments: an enrolment ties a student
 * to a campus, and moving it would silently move the student's history. Batches
 * that have enrolments must be resolved (or the course left where it is) first.
 */
final class BranchMoveService
{
    /**
     * Replay the move on a concurrency error (Postgres 40P01 deadlock, 40001
     * serialization failure): the move is safe to run again from scratch, and a
     * transient lock conflict should not reach staff as a 500.
     */
    private const TRANSACTION_ATTEMPTS = 5;

    /**
     * @param  bool  $includeBatches  move a course's batches with it
     *
     * @throws ValidationException when the move would break or collide
     */
    public function move(Model $record, Branch $target, bool $includeBatches = false): void
    {
        $actor = Auth::user();

        abort_unless(
            $actor instanceof User && $actor->isSuperAdmin(),
            403,
            __('platform.branch.only_super_admin'),
        );

        $supported = $record instanceof Course || $record instanceof Batch || $record instanceof Student;

        abort_unless($supported, 422, __('platform.branch.move_unsupported'));

        $targetBranchId = (int) $target->getKey();

        if ((int) $record->getAttribute('branch_id') === $targetBranchId) {
            throw ValidationException::withMessages([
                'branch_id' => __('platform.branch.same_branch'),
            ]);
        }

        /*
         * The guards run *inside* the transaction, after the moving record and its
         * batches are locked. Checking first and writing afterwards would leave a
         * window where an enrolment or batch could be created between the check
         * and the update, and the move would then carry a record that gained
         * dependants in the meantime.
         *
         * The locks are what makes the re-check meaningful: inserting an enrolment
         * takes a KEY SHARE lock on its batch and student rows, which conflicts
         * with the FOR UPDATE held here, so a concurrent insert waits or fails
         * instead of slipping past the count.
         */
        try {
            DB::transaction(function () use ($record, $targetBranchId, $includeBatches): void {
                $locked = $this->lock($record);

                // A trashed record is institutional history, not something staff can
                // see or act on; moving it would change ownership of data nobody can
                // reach. Its identifiers stay reserved (the unique indexes still
                // cover soft-deleted rows), so a live record cannot take them either.
                if (($locked instanceof Course || $locked instanceof Batch || $locked instanceof Student)
                    && $locked->trashed()
                ) {
                    throw ValidationException::withMessages([
                        'branch_id' => __('platform.branch.trashed'),
                    ]);
                }

                // The check above ran against the caller's copy. A concurrent move
                // may already have landed the record on the target, and this is the
                // authoritative reading: refuse it rather than quietly re-applying
                // a move that is a no-op by now.
                if ((int) $locked->getAttribute('branch_id') === $targetBranchId) {
                    throw ValidationException::withMessages([
                        'branch_id' => __('platform.branch.same_branch'),
                    ]);
                }

                $batches = $locked instanceof Course ? $this->lockBatchesFor($locked) : new Collection;

                $this->guard($locked, $batches, $targetBranchId, $includeBatches);

                foreach ($batches as $batch) {
                    $batch->update(['branch_id' => $targetBranchId]);
                }

                $locked->update(['branch_id' => $targetBranchId]);
            }, self::TRANSACTION_ATTEMPTS);
        } catch (UniqueConstraintViolationException $exception) {
            // Re-throw unknown constraints so a different unique violation cannot be
            // silently swallowed.
            if (! self::violatesIdentifierIndex($exception, $record::class)) {
                throw $exception;
            }

            // An identifier index collided after the guard. Since the guard is
            // limited to the target branch, a concurrent insert or a soft-deleted
            // row whose identifier the guard cannot see is still the only remaining
            // explanation; surface it as the identifier_taken validation error.
            $this->failIdentifierTaken($record);
        } catch (DeadlockException|QueryException $exception) {
            // Two cases reach here rather than being retried: the move was called
            // inside a caller's own transaction, where Laravel cannot know how much
            // of the outer work to undo, or every retry lost. Neither is the user's
            // fault and neither should read as a server error.
            if (! $this->isConcurrencyFailure($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'branch_id' => __('platform.branch.concurrent_move'),
            ]);
        }
    }

    /**
     * Identifier-unique index names kept by this service, keyed by the record
     * class the move touches. Anything absent from here is treated as unknown and
     * re-thrown.
     *
     * @return non-empty-array<string>
     */
    private static function identifierIndexNames(string $className): array
    {
        return match ($className) {
            Course::class => ['courses_branch_code_idx_unique', 'courses_branch_slug_idx_unique'],
            Batch::class => ['batches_branch_code_idx_unique'],
            Student::class => ['students_branch_student_no_idx_unique'],
            default => [],
        };
    }

    /**
     * Identifier columns behind those indexes, for drivers that do not report the
     * constraint name (SQLite names its indexes itself and Laravel leaves the
     * parsed index empty there).
     *
     * @return list<array{0: string, 1: string}>
     */
    private static function identifierIndexColumns(string $className): array
    {
        return match ($className) {
            Course::class => [['branch_id', 'code'], ['branch_id', 'slug']],
            Batch::class => [['branch_id', 'code']],
            Student::class => [['branch_id', 'student_no']],
            default => [],
        };
    }

    private static function violatesIdentifierIndex(UniqueConstraintViolationException $exception, string $className): bool
    {
        $indexNames = self::identifierIndexNames($className);
        $expectedColumns = self::identifierIndexColumns($className);

        if ($indexNames === [] || $expectedColumns === []) {
            return false;
        }

        if ($exception->index !== null) {
            return in_array($exception->index, $indexNames, true);
        }

        // SQLite populates the columns instead of an index name.
        $columns = $exception->columns;

        if ($columns === []) {
            return false;
        }

        sort($columns);

        foreach ($expectedColumns as $expected) {
            sort($expected);

            if ($columns === $expected) {
                return true;
            }
        }

        return false;
    }

    private function isConcurrencyFailure(\Throwable $exception): bool
    {
        if ($exception instanceof DeadlockException) {
            return true;
        }

        /** @var ConcurrencyErrorDetectorContract $detector */
        $detector = app()->bound(ConcurrencyErrorDetectorContract::class)
            ? app(ConcurrencyErrorDetectorContract::class)
            : new ConcurrencyErrorDetector;

        return $detector->causedByConcurrencyError($exception);
    }

    private function failIdentifierTaken(Model $record): never
    {
        $identifier = match (true) {
            $record instanceof Course, $record instanceof Batch => (string) $record->getAttribute('code'),
            $record instanceof Student => (string) $record->getAttribute('student_no'),
            default => '',
        };

        throw ValidationException::withMessages([
            'branch_id' => __('platform.branch.identifier_taken', [
                'identifier' => $identifier,
            ]),
        ]);
    }

    private function lock(Model $record): Model
    {
        $locked = $record->newQueryWithoutScopes()
            ->whereKey($record->getKey())
            ->lockForUpdate()
            ->first();

        abort_if($locked === null, 404);

        return $locked;
    }

    /** @return Collection<int, Batch> */
    private function lockBatchesFor(Course $course): Collection
    {
        return Batch::withoutBranchScope(
            // @allow-cross-branch: locking the dependants that move with the course
            // Deterministic lock order. A batch belongs to one course and the course
            // row is locked first, so no two moves can overlap here today; ordering
            // keeps the sequence predictable if a move ever spans several courses.
            fn (): Collection => Batch::query()
                ->where('course_id', $course->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->get(),
        );
    }

    /**
     * All rules that depend on other records. Re-run inside the transaction while
     * the locked rows are held.
     *
     * @param  Collection<int, Batch>  $batches
     */
    private function guard(Model $record, Collection $batches, int $targetBranchId, bool $includeBatches): void
    {
        if ($batches->isNotEmpty() && ! $includeBatches) {
            throw ValidationException::withMessages([
                'branch_id' => __('platform.branch.has_batches'),
            ]);
        }

        if ($batches->isNotEmpty()) {
            $this->assertBatchesMovable($batches, $targetBranchId);
        }

        $this->assertNoDependentEnrolments($record);
        $this->assertIdentifierAvailable($record, $targetBranchId);
    }

    /** @param  Collection<int, Batch>  $batches */
    private function assertBatchesMovable(Collection $batches, int $targetBranchId): void
    {
        $enrolments = Enrollment::withoutBranchScope(
            // @allow-cross-branch: checking the batches being moved
            fn (): int => Enrollment::query()->whereIn('batch_id', $batches->modelKeys())->count(),
        );

        if ($enrolments > 0) {
            throw ValidationException::withMessages([
                'branch_id' => __('platform.branch.batches_have_enrollments'),
            ]);
        }

        $movingCodes = $batches->pluck('code')->filter()->all();

        $taken = Batch::withoutBranchScope(
            // @allow-cross-branch: checking the target branch for a collision
            fn (): array => Batch::query()
                ->where('branch_id', $targetBranchId)
                ->whereIn('code', $movingCodes)
                ->pluck('code')
                ->all(),
        );

        if ($taken !== []) {
            throw ValidationException::withMessages([
                'branch_id' => __('platform.branch.identifier_taken', [
                    'identifier' => (string) $taken[0],
                ]),
            ]);
        }
    }

    private function assertNoDependentEnrolments(Model $record): void
    {
        if (! $record instanceof Batch && ! $record instanceof Student) {
            return;
        }

        $column = $record instanceof Batch ? 'batch_id' : 'student_id';

        $enrolments = Enrollment::withoutBranchScope(
            // @allow-cross-branch: counting dependants of the record being moved
            fn (): int => Enrollment::query()->where($column, $record->getKey())->count(),
        );

        if ($enrolments > 0) {
            throw ValidationException::withMessages([
                'branch_id' => __('platform.branch.has_enrollments'),
            ]);
        }
    }

    /**
     * Codes, slugs and student numbers are unique per branch, so a move can land
     * on an identifier the target branch already uses.
     */
    private function assertIdentifierAvailable(Model $record, int $targetBranchId): void
    {
        $identifiers = match (true) {
            $record instanceof Course => [
                'code' => $record->getAttribute('code'),
                'slug' => $record->getAttribute('slug'),
            ],
            $record instanceof Batch => ['code' => $record->getAttribute('code')],
            $record instanceof Student => ['student_no' => $record->getAttribute('student_no')],
            default => [],
        };

        if ($identifiers === []) {
            return;
        }

        // Soft-deleted rows stay excluded here on purpose: they still hold the
        // unique index, so that collision is mapped to the same validation error
        // from the database exception instead of being hidden by this query.
        $taken = app(BranchContext::class)->runWithoutScope(
            // @allow-cross-branch: checking the target branch for a collision
            fn (): bool => $record->newQuery()
                ->where('branch_id', $targetBranchId)
                ->whereKeyNot($record->getKey())
                ->where(function ($query) use ($identifiers): void {
                    foreach ($identifiers as $column => $value) {
                        $query->orWhere((string) $column, $value);
                    }
                })
                ->exists(),
        );

        if ($taken) {
            $this->failIdentifierTaken($record);
        }
    }
}
