<?php

declare(strict_types=1);

namespace App\Modules\Students\Policies;

use App\Modules\Platform\Models\User;
use App\Modules\Students\Models\Student;

final class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('students.student.view');
    }

    public function view(User $user, Student $student): bool
    {
        return $user->can('students.student.view') && $this->withinBranch($user, $student);
    }

    public function create(User $user): bool
    {
        return $user->can('students.student.create');
    }

    public function update(User $user, Student $student): bool
    {
        return $user->can('students.student.update') && $this->withinBranch($user, $student);
    }

    public function delete(User $user, Student $student): bool
    {
        return $user->can('students.student.update') && $this->withinBranch($user, $student);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('students.student.update');
    }

    public function restore(User $user, Student $student): bool
    {
        return $user->can('students.student.update') && $this->withinBranch($user, $student);
    }

    /** A student record is institutional history; it is never erased. */
    public function forceDelete(User $user, Student $student): bool
    {
        return false;
    }

    private function withinBranch(User $user, Student $student): bool
    {
        return $user->isSuperAdmin() || $user->branch_id === $student->branch_id;
    }
}
