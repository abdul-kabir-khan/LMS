<?php

declare(strict_types=1);

namespace App\Modules\Learning\Http\Controllers;

use App\Modules\Learning\Models\LrnCourseMapping;
use App\Modules\Learning\Services\LearningService;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Support\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

/**
 * Handles LMS/Moodle integration operations from the admin panel.
 *
 * Routes under the `learning.*` prefix require the `learning.mapping.manage`
 * ability (ADR-003), and every one of them is branch-scoped: `LrnCourseMapping`
 * carries the `BelongsToBranch` trait, so a branch administrator only lists,
 * edits and claims their own branch's mappings while an institute-level actor
 * sees all of them (ADR-010).
 */
final class LearningController extends Controller
{
    /**
     * Display the course mapping index.
     * Shows all Moodle course mappings with their sync status.
     */
    public function index(): View
    {
        $mappings = LrnCourseMapping::with('branch')
            ->orderBy('last_sync_at', 'desc')
            ->get();

        return view('learning.mappings.index', compact('mappings'));
    }

    /**
     * Show the form for creating a new course mapping.
     *
     * Whether the branch is chosen here follows the branch context, which is
     * the same rule the claim guard applies: an unscoped actor picks the branch,
     * everyone else sees their own branch as fixed text and posts it hidden. The
     * form therefore can never offer a choice the service would reject.
     */
    public function create(): View
    {
        $branchId = app(BranchContext::class)->id();

        return view('learning.mappings.create', [
            'branchId' => $branchId,
            'canChooseBranch' => $branchId === null,
            'branch' => $branchId === null ? null : Branch::query()->find($branchId),
        ]);
    }

    /**
     * Store a new course mapping.
     *
     * A scoped actor claims inside the branch they act in, so that branch is read
     * from the context and never from the request: the form posts no branch at
     * all, and a branch a client sends anyway is ignored rather than trusted.
     * Only an unscoped actor names the branch, and that value is validated.
     */
    public function store(Request $request, LearningService $service): RedirectResponse
    {
        $contextBranchId = app(BranchContext::class)->id();

        /** @var array{branch_id: int, moodle_course_id: string, moodle_category_code: string|null, ims_fee_structure_id: int} $validated */
        $validated = $request->validate([
            'branch_id' => $contextBranchId === null
                ? ['required', 'exists:plt_branches,id']
                : ['nullable', 'integer'],
            'moodle_course_id' => ['required', 'string', 'max:255'],
            'moodle_category_code' => ['nullable', 'string', 'max:100'],
            'ims_fee_structure_id' => ['required', 'exists:fee_structures,id'],
        ], [
            'branch_id.required' => __('learning.mapping.branch_required'),
            'branch_id.exists' => __('learning.mapping.branch_not_found'),
            'ims_fee_structure_id.exists' => __('learning.mapping.fee_structure_not_found'),
        ]);

        $service->claimCourseMapping(
            $contextBranchId ?? (int) $validated['branch_id'],
            (int) $validated['ims_fee_structure_id'],
            $validated['moodle_course_id'],
        );

        return redirect()
            ->route('learning.mappings.index')
            ->with('status', __('learning.mapping.claimed'))
            ->with('type', 'success');
    }

    /**
     * Show the form for editing a course mapping.
     */
    public function edit(LrnCourseMapping $mapping): View
    {
        return view('learning.mappings.edit', compact('mapping'));
    }

    /**
     * Update a course mapping's sync status.
     */
    public function updateSyncStatus(Request $request, LrnCourseMapping $mapping): RedirectResponse
    {
        $validated = $request->validate([
            'sync_status' => ['required', 'in:pending,succeeded,failed'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $syncStatus = (string) $validated['sync_status'];

        if ($syncStatus === 'succeeded') {
            $mapping->markSynced();
        } elseif ($syncStatus === 'failed') {
            $mapping->markFailed((string) ($validated['reason'] ?? ''));
        } else {
            $mapping->sync_status = $syncStatus;
            $mapping->reason = null;
        }

        $mapping->save();

        return back()
            ->with('status', __('learning.mapping.status_updated'))
            ->with('type', 'info');
    }
}
