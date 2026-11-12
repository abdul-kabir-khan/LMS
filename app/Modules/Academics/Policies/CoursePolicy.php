<?php

declare(strict_types=1);

namespace App\Modules\Academics\Policies;

use App\Modules\Academics\Models\Course;
use App\Modules\Platform\Models\User;

/**
 * Courses are branch-scoped: holding the permission is not enough, the record
 * must belong to the actor's branch (SECURITY.md §3.2).
 */
final class CoursePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('academics.course.manage');
    }

    public function view(User $user, Course $course): bool
    {
        return $user->can('academics.course.manage') && $this->withinBranch($user, $course);
    }

    public function create(User $user): bool
    {
        return $user->can('academics.course.manage');
    }

    public function update(User $user, Course $course): bool
    {
        return $user->can('academics.course.manage') && $this->withinBranch($user, $course);
    }

    public function delete(User $user, Course $course): bool
    {
        return $user->can('academics.course.manage') && $this->withinBranch($user, $course);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('academics.course.manage');
    }

    public function restore(User $user, Course $course): bool
    {
        return $user->can('academics.course.manage') && $this->withinBranch($user, $course);
    }

    public function forceDelete(User $user, Course $course): bool
    {
        return false;
    }

    private function withinBranch(User $user, Course $course): bool
    {
        return $user->isSuperAdmin() || $user->branch_id === $course->branch_id;
    }
}
