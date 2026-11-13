<?php

declare(strict_types=1);

namespace App\Modules\Students\Services;

use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Links guardians to students.
 *
 * A student has at most one primary guardian: that is the person contacted about
 * fees and attendance, so "two primaries" would leave the decision ambiguous.
 * The invariant is enforced here rather than by a form, and detaching the primary
 * promotes the remaining guardian instead of leaving the student without one.
 */
final class GuardianService
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createFor(Student $student, array $attributes, bool $primary = false): Guardian
    {
        return DB::transaction(function () use ($student, $attributes, $primary): Guardian {
            /** @var Guardian $guardian */
            $guardian = Guardian::query()->create([...$attributes, 'branch_id' => $student->branch_id]);

            $this->link($student, $guardian, $primary);

            return $guardian;
        });
    }

    public function link(Student $student, Guardian $guardian, bool $primary = false): void
    {
        if ($guardian->branch_id !== $student->branch_id) {
            throw ValidationException::withMessages([
                'guardian_id' => __('academics.guardian.cross_branch'),
            ]);
        }

        DB::transaction(function () use ($student, $guardian, $primary): void {
            $firstGuardian = $student->guardians()->count() === 0;

            if ($primary) {
                $this->clearPrimary($student);
            }

            $student->guardians()->syncWithoutDetaching([
                $guardian->id => ['is_primary' => $primary || $firstGuardian],
            ]);
        });
    }

    public function setPrimary(Student $student, Guardian $guardian): void
    {
        if (! $student->guardians()->whereKey($guardian->id)->exists()) {
            throw ValidationException::withMessages([
                'guardian_id' => __('academics.guardian.not_linked'),
            ]);
        }

        DB::transaction(function () use ($student, $guardian): void {
            $this->clearPrimary($student);

            $student->guardians()->updateExistingPivot($guardian->id, ['is_primary' => true]);
        });
    }

    public function unlink(Student $student, Guardian $guardian): void
    {
        DB::transaction(function () use ($student, $guardian): void {
            $linked = $student->guardians()->whereKey($guardian->id)->first();

            if ($linked === null) {
                return;
            }

            $wasPrimary = (bool) $linked->pivot?->is_primary;

            $student->guardians()->detach($guardian->id);

            if (! $wasPrimary) {
                return;
            }

            $successor = $student->guardians()->orderBy('student_guardians.id')->first();

            if ($successor !== null) {
                $student->guardians()->updateExistingPivot($successor->id, ['is_primary' => true]);
            }
        });
    }

    public function primaryFor(Student $student): ?Guardian
    {
        return $student->guardians()->wherePivot('is_primary', true)->first();
    }

    private function clearPrimary(Student $student): void
    {
        $student->guardians()->newPivotStatement()
            ->where('student_id', $student->getKey())
            ->update(['is_primary' => false, 'updated_at' => now()]);
    }
}
