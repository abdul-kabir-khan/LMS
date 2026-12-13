<?php

declare(strict_types=1);

namespace App\Modules\Academics\Http\Controllers;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Support\LaunchBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The public course catalog (ROADMAP Phase 3).
 *
 * A visitor has no branch context, so the public face is the launch branch from
 * `LaunchBranch`. Only published courses are ever exposed: an unpublished course
 * is treated as non-existent, so its detail page 404s rather than leaking a draft.
 */
final class PublicCatalogController
{
    public function __construct(private readonly LaunchBranch $launchBranch) {}

    public function index(Request $request): View
    {
        $branch = $this->launchBranch->current();
        $base = $this->publishedCoursesIn($branch);
        $filters = $request->validate([
            'program' => 'nullable|integer|min:1',
            'mode' => 'nullable|in:physical,online,hybrid',
            'level' => 'nullable|string|max:50',
            'weeks' => 'nullable|integer|min:1',
        ]);
        $options = (clone $base)->get(['program_id', 'mode', 'level', 'duration_weeks']);
        foreach (['program' => 'program_id', 'mode' => 'mode', 'level' => 'level', 'weeks' => 'duration_weeks'] as $key => $column) {
            if (isset($filters[$key])) {
                $base->where($column, $filters[$key]);
            }
        }

        return view('catalog.index', [
            'branch' => $branch,
            'courses' => $base->get(),
            'options' => [
                'program' => $options->pluck('program.name', 'program_id')->filter()->sort(),
                'mode' => $options->mapWithKeys(fn (Course $course) => [$course->mode->value => $course->mode->getLabel()]),
                'level' => $options->pluck('level', 'level')->filter()->sort(),
                'weeks' => $options->pluck('duration_weeks', 'duration_weeks')->sort(),
            ],
        ]);
    }

    public function show(string $slug): View
    {
        $branch = $this->launchBranch->current();

        $course = $this->publishedCoursesIn($branch)
            ->where('slug', $slug)
            ->firstOrFail();

        return view('catalog.show', [
            'branch' => $branch,
            'course' => $course,
            'batches' => Batch::query()->where('course_id', $course->id)->where('branch_id', $branch->id)
                ->whereIn('status', [BatchStatus::Planned, BatchStatus::Active])
                ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
                ->with('instructor:id,name')->withCount(['activeEnrollments', 'heldOffers'])
                ->orderBy('start_date')->get(),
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
}
