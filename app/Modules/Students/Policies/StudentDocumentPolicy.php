<?php

declare(strict_types=1);

namespace App\Modules\Students\Policies;

use App\Modules\Platform\Models\User;
use App\Modules\Students\Models\StudentDocument;

/**
 * Viewing and downloading needs the document permission; changing a document is
 * a student-record change. The branch check goes through the student because the
 * document row carries no branch of its own.
 */
final class StudentDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('students.document.view');
    }

    public function view(User $user, StudentDocument $document): bool
    {
        return $user->can('students.document.view') && $this->withinBranch($user, $document);
    }

    public function create(User $user): bool
    {
        return $user->can('students.student.update');
    }

    public function update(User $user, StudentDocument $document): bool
    {
        return $user->can('students.student.update') && $this->withinBranch($user, $document);
    }

    public function delete(User $user, StudentDocument $document): bool
    {
        return $user->can('students.student.update') && $this->withinBranch($user, $document);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('students.student.update');
    }

    public function verify(User $user, StudentDocument $document): bool
    {
        return $user->can('students.document.verify') && $this->withinBranch($user, $document);
    }

    private function withinBranch(User $user, StudentDocument $document): bool
    {
        return $user->isSuperAdmin() || $user->branch_id === $document->student?->branch_id;
    }
}
