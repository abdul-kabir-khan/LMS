<?php

declare(strict_types=1);

namespace App\Modules\Academics\Services;

use App\Modules\Academics\Models\Course;
use Illuminate\Database\Eloquent\Collection;

/**
 * The published courses one branch offers to the public site and to applicants.
 *
 * Admissions asks this instead of querying `courses` itself: the module boundary
 * rule (AI_DEVELOPMENT_RULES §9) only allows reaching into another module through
 * its entry point. The branch is always resolved server-side by the caller from
 * its own account — never from request input.
 */
final class PublishedCatalog
{
    /** @return Collection<int, Course> */
    public function forBranch(int $branchId): Collection
    {
        return Course::query()
            ->where('branch_id', $branchId)
            ->where('is_published', true)
            ->orderBy('code')
            ->get();
    }

    public function find(int $branchId, int $courseId): ?Course
    {
        return Course::query()
            ->where('branch_id', $branchId)
            ->where('is_published', true)
            ->whereKey($courseId)
            ->first();
    }
}
