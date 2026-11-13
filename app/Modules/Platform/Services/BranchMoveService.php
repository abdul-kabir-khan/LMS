<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a record between branches — the one operation the edit forms deliberately
 * cannot do.
 *
 * Only a super administrator may move: the branch is a record's ownership, and a
 * move changes who can see it. Moves are refused while dependent records exist,
 * because a course's batches, or a batch's and student's enrollments, would keep
 * pointing at the old campus. Every move is audited by the model observers with a
 * before/after branch_id.
 */
final class BranchMoveService
{
    /**
     * @throws ValidationException when the move would break or collide
     */
    public function move(Model $record, Branch $target): void
    {
        $actor = Auth::user();

        abort_unless(
            $actor instanceof User && $actor->isSuperAdmin(),
            403,
            __('platform.branch.only_super_admin'),
        );

        $supported = $record instanceof Course || $record instanceof Batch || $record instanceof Student;

        abort_unless($supported, 422, __('platform.branch.move_unsupported'));

        if ((int) $record->getAttribute('branch_id') === (int) $target->getKey()) {
            throw ValidationException::withMessages([
                'branch_id' => __('platform.branch.same_branch'),
            ]);
        }

        $this->assertNoDependents($record);
        $this->assertIdentifierAvailable($record, (int) $target->getKey());

        DB::transaction(function () use ($record, $target): void {
            $record->update(['branch_id' => (int) $target->getKey()]);
        });
    }

    private function assertNoDependents(Model $record): void
    {
        if ($record instanceof Course) {
            $batches = Batch::withoutBranchScope(
                // @allow-cross-branch: counting dependants of the record being moved
                fn (): int => Batch::query()->where('course_id', $record->getKey())->count(),
            );

            if ($batches > 0) {
                throw ValidationException::withMessages([
                    'branch_id' => __('platform.branch.has_batches'),
                ]);
            }
        }

        if ($record instanceof Batch || $record instanceof Student) {
            $column = $record instanceof Batch ? 'batch_id' : 'student_id';

            $enrollments = Enrollment::withoutBranchScope(
                // @allow-cross-branch: counting dependants of the record being moved
                fn (): int => Enrollment::query()->where($column, $record->getKey())->count(),
            );

            if ($enrollments > 0) {
                throw ValidationException::withMessages([
                    'branch_id' => __('platform.branch.has_enrollments'),
                ]);
            }
        }
    }

    /**
     * Codes, slugs and student numbers are unique per branch, so a move can land
     * on an identifier the target branch already uses.
     */
    private function assertIdentifierAvailable(Model $record, int $targetBranchId): void
    {
        if ($record instanceof Course) {
            $taken = Course::withoutBranchScope(
                // @allow-cross-branch: checking the target branch for a collision
                fn (): bool => Course::query()
                    ->where('branch_id', $targetBranchId)
                    ->where(function ($query) use ($record): void {
                        $query->where('code', $record->getAttribute('code'))
                            ->orWhere('slug', $record->getAttribute('slug'));
                    })
                    ->whereKeyNot($record->getKey())
                    ->exists(),
            );

            if ($taken) {
                throw ValidationException::withMessages([
                    'branch_id' => __('platform.branch.identifier_taken', [
                        'identifier' => (string) $record->getAttribute('code'),
                    ]),
                ]);
            }
        }

        if ($record instanceof Batch) {
            $taken = Batch::withoutBranchScope(
                // @allow-cross-branch: checking the target branch for a collision
                fn (): bool => Batch::query()
                    ->where('branch_id', $targetBranchId)
                    ->where('code', $record->getAttribute('code'))
                    ->whereKeyNot($record->getKey())
                    ->exists(),
            );

            if ($taken) {
                throw ValidationException::withMessages([
                    'branch_id' => __('platform.branch.identifier_taken', [
                        'identifier' => (string) $record->getAttribute('code'),
                    ]),
                ]);
            }
        }

        if ($record instanceof Student) {
            $taken = Student::withoutBranchScope(
                // @allow-cross-branch: checking the target branch for a collision
                fn (): bool => Student::query()
                    ->where('branch_id', $targetBranchId)
                    ->where('student_no', $record->getAttribute('student_no'))
                    ->whereKeyNot($record->getKey())
                    ->exists(),
            );

            if ($taken) {
                throw ValidationException::withMessages([
                    'branch_id' => __('platform.branch.identifier_taken', [
                        'identifier' => (string) $record->getAttribute('student_no'),
                    ]),
                ]);
            }
        }
    }
}
