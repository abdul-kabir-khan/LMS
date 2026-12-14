<?php

declare(strict_types=1);

namespace App\Modules\Academics\Http\Controllers;

use App\Modules\Academics\Enums\AttendanceStatus;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Academics\Services\AttendanceRegister;
use App\Modules\Platform\Models\User;
use chillerlan\QRCode\QRCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class AttendanceController
{
    public function __construct(private readonly AttendanceRegister $register) {}

    public function index(Request $request): View
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $data = $request->validate(['day' => ['nullable', 'date_format:Y-m-d']]);
        $today = now($actor->branch->timezone ?? $actor->timezone)->toDateString();
        $day = $data['day'] ?? $today;
        $query = $this->register->visibleTo($actor);
        $sessions = (clone $query)->whereDate('date', $day)->orderBy('starts_at')->get();
        $next = $query->whereDate('date', '>', $day)->orderBy('date')->first();

        return view('teaching.index', compact('sessions', 'day', 'today', 'next'));
    }

    public function show(Request $request, TimetableSession $session): View
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $data = $this->register->roster($actor, $session);
        $link = CheckInController::link($data['session']);
        $qr = $link ? (new QRCode)->render($link) : null;

        return view('teaching.roster', $data + compact('link', 'qr'));
    }

    public function store(Request $request, TimetableSession $session): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $data = $request->validate([
            'version' => ['required', 'string', 'size:64'],
            'marks' => ['required', 'array', 'min:1'],
            'marks.*' => ['required', 'string', Rule::enum(AttendanceStatus::class)],
        ]);
        $this->register->save($actor, $session, $data['marks'], $data['version']);

        return to_route('filament.teaching.roster', $session)->with('status', __('attendance.saved'));
    }
}
