<?php

declare(strict_types=1);

namespace App\Modules\Academics\Http\Controllers;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Enums\SessionStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Students\Enums\StudentStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

final class CheckInController
{
    public static function link(TimetableSession $slot): ?string
    {
        if ($slot->status !== SessionStatus::Scheduled) {
            return null;
        }
        $zone = $slot->batch->branch->timezone;
        $start = Carbon::parse($slot->date->toDateString().' '.$slot->starts_at, $zone);
        $end = $start->copy()->addMinutes(30);
        if (now()->lt($start) || now()->gte($end)) {
            return null;
        }

        return URL::temporarySignedRoute('applicant.checkin', $end, ['session' => $slot->id]);
    }

    public function __invoke(Request $request, TimetableSession $session): Response
    {
        $user = $request->user();
        abort_unless($user->isActive(), 403);

        return DB::transaction(function () use ($request, $session, $user): Response {
            $batch = Batch::query()->where('branch_id', $user->branch_id)->where('status', '!=', BatchStatus::Cancelled)
                ->whereHas('branch', fn ($query) => $query->where('is_active', true))->lockForUpdate()->findOrFail($session->batch_id);
            $slot = TimetableSession::query()->where('batch_id', $batch->id)->lockForUpdate()->findOrFail($session->id);
            $slot->setRelation('batch', $batch);
            $url = self::link($slot);
            abort_unless($url !== null && hash_equals($url, $request->fullUrl()), 403);
            $entry = $batch->enrollments()->where('status', EnrollmentStatus::Active)->where('branch_id', $batch->branch_id)
                ->whereDate('enrolled_at', '<=', $slot->date)->whereHas('student', fn ($query) => $query
                ->where('user_id', $user->id)->where('branch_id', $batch->branch_id)->where('status', StudentStatus::Active))
                ->lockForUpdate()->firstOrFail();
            $key = ['session_id' => $slot->id, 'enrollment_id' => $entry->id];
            $done = DB::table('session_check_ins')->where($key)->exists();
            if ($request->isMethod('post')) {
                abort_if($done, 409, __('attendance.checked_in'));
                DB::table('session_check_ins')->insert($key + ['checked_in_at' => now()]);
                $done = true;
            }

            return response()->view('applicant.checkin', compact('batch', 'slot', 'url', 'done'))
                ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
        });
    }
}
