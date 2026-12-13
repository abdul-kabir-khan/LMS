<?php

declare(strict_types=1);

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Platform\Models\User;
use App\Modules\Students\Services\StudentCsvImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class StudentImportController
{
    public function create(Request $request): View
    {
        return view('students.import', ['branchId' => $this->branchId($request)]);
    }

    public function store(Request $request, StudentCsvImport $import): RedirectResponse
    {
        $branchId = $this->branchId($request);
        $data = $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);

        return back()->with('import_results', $import->handle($data['file'], $branchId));
    }

    private function branchId(Request $request): int
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->isActive() && $actor->branch?->is_active, 403);

        return (int) $actor->branch_id;
    }
}
