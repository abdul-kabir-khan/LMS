<?php

declare(strict_types=1);

namespace App\Modules\Academics\Http\Controllers;

use App\Modules\Academics\Services\Gradebook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ExamController
{
    public function __construct(private Gradebook $book) {}

    public function index(Request $request): View
    {
        return view('teaching.batches', [
            'batches' => $this->book->batches($request->user())->withCount(['exams', 'activeEnrollments',
                'exams as pending_count' => fn ($q) => $q->where('status', 'draft')])->orderByDesc('id')->paginate(20),
        ]);
    }

    public function show(Request $request, int $batch): View
    {
        return view('teaching.gradebook', $this->book->report($request->user(), $batch));
    }

    public function create(Request $request, int $batch): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:120', 'type' => 'required|in:written,practical,oral,project',
            'exam_date' => 'required|date_format:Y-m-d', 'full_marks' => 'required|integer|min:1|max:10000',
            'weight_percent' => 'required|integer|min:1|max:100', 'partial' => 'sometimes|boolean',
        ]);
        $this->book->create($request->user(), $batch, $data);

        return back()->with('status', __('assessment.added'));
    }

    public function record(Request $request, int $batch, int $exam): RedirectResponse
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:1', 'action' => 'required|in:save,submit,reopen,remove',
            'marks' => 'sometimes|array', 'marks.*' => ['nullable', 'regex:/^(?:absent|[0-9]{1,5})$/D'],
            'reason' => 'required_if:action,reopen|nullable|string|max:255',
        ]);
        $this->book->record($request->user(), $batch, $exam, $data);

        return back()->with('status', __('assessment.saved'));
    }

    public function publish(Request $request, int $batch): RedirectResponse
    {
        $data = $request->validate([
            'revision' => 'required|string|size:64', 'limits' => 'required|array:A,B,C,D',
            'limits.A' => 'required|integer|max:100|gt:limits.B', 'limits.B' => 'required|integer|gt:limits.C',
            'limits.C' => 'required|integer|gt:limits.D', 'limits.D' => 'required|integer|min:1',
        ]);
        $this->book->publish($request->user(), $batch, array_map('intval', $data['limits']), $data['revision']);

        return back()->with('status', __('assessment.published'));
    }
}
