<?php

declare(strict_types=1);

namespace App\Modules\Academics\Http\Controllers;

use App\Modules\Academics\Models\Course;
use App\Modules\Platform\Models\Branch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;

/**
 * The public course catalog (ROADMAP Phase 3).
 *
 * A visitor has no branch context, so the public face is the launch branch from
 * `config('institute.default_branch_code')`, falling back to the oldest active
 * branch. Only published courses are ever exposed: an unpublished course is
 * treated as non-existent, so its detail page 404s rather than leaking a draft.
 */
final class PublicCatalogController
{
    public function index(): View
    {
        $branch = $this->branch();

        return view('catalog.index', [
            'branch' => $branch,
            'courses' => $this->publishedCoursesIn($branch)->get(),
        ]);
    }

    public function show(string $slug): View
    {
        $branch = $this->branch();

        $course = $this->publishedCoursesIn($branch)
            ->where('slug', $slug)
            ->firstOrFail();

        return view('catalog.show', [
            'branch' => $branch,
            'course' => $course,
        ]);
    }

    /**
     * @return Builder<Course>
     */
    private function publishedCoursesIn(Branch $branch): Builder
    {
        return Course::withoutBranchScope(
            // @allow-cross-branch: the public catalog reads the launch branch's catalog by design
            fn (): Builder => Course::query()
                ->where('branch_id', $branch->id)
                ->where('is_published', true)
                ->with('program')
                ->orderBy('code'),
        );
    }

    private function branch(): Branch
    {
        $code = (string) config('institute.default_branch_code', 'MAIN');

        return Branch::query()
            ->where('is_active', true)
            ->where('code', $code)
            ->first()
            ?? Branch::query()->where('is_active', true)->orderBy('id')->firstOrFail();
    }
}
