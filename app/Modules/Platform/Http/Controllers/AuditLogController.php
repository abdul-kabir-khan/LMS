<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

final class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate([
            'actor_id' => 'nullable|integer|min:1',
            'entity_type' => 'nullable|string|max:255',
            'action' => 'nullable|string|max:255',
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d',
        ]);
        $query = AuditLog::query()->with('actor:id,name');

        // SECURITY.md §3.2: institute-level roles read the whole trail, everyone
        // else only the rows their own branch produced. Rows with no branch come
        // from institute-level actions and stay out of a branch administrator's
        // view rather than leaking across branches. The route's `can:` check has
        // already proved the actor may read audit rows at all.
        $user = $request->user();

        if ($user instanceof User && ! $user->hasAnyRole(User::INSTITUTE_LEVEL_ROLES)) {
            $query->where('branch_id', $user->branch_id);
        }

        if ($request->filled('actor_id')) {
            $query->where('actor_id', $request->actor_id);
        }

        if ($request->filled('action')) {
            $query->where('action', $request->input('action'));
        }

        if ($request->filled('entity_type')) {
            $query->where('entity_type', $request->entity_type);
        }

        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date_from.' 00:00:00');
        }

        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->date_to.' 23:59:59');
        }

        return view('platform.audit-logs', [
            'auditLogs' => $query->orderByDesc('created_at')
                ->paginate(50)
                ->withQueryString(),
        ]);
    }
}
