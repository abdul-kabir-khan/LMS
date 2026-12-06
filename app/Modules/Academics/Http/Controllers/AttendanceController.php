<?php

declare(strict_types=1);

namespace App\Modules\Academics\Http\Controllers;

use App\Modules\Academics\Models\Attendance;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Students\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;

/**
 * Handles attendance capture and check-in flows.
 *
 * Supports two modes:
 * 1. Staff-led: Staff marks attendance via the Filament panel.
 * 2. Student-led: Student checks in via QR code on their mobile.
 */
final class AttendanceController extends Controller
{
    /**
     * Staff marks attendance for a session.
     *
     * Only staff with the `attendance:mark` ability can access this.
     */
    public function markStaff(Request $request, TimetableSession $session): JsonResponse
    {
        $validated = $request->validate([
            'student_ids' => ['required', 'array'],
            'student_ids.*' => ['exists:students,id'],
            'present' => ['required', 'boolean'],
        ]);

        $records = [];
        foreach ($validated['student_ids'] as $studentId) {
            $attendance = Attendance::where('attendable_type', TimetableSession::class)
                ->where('attendable_id', $session->id)
                ->first();

            if ($attendance === null) {
                $attendance = new Attendance([
                    'attendable_type' => TimetableSession::class,
                    'attendable_id' => $session->id,
                ]);
            }

            if ($validated['present']) {
                $attendance->markPresent();
            } else {
                $attendance->markAbsent();
            }
            $records[] = $attendance;
        }

        return response()->json([
            'success' => true,
            'marked' => count($records),
            'session_id' => $session->id,
        ]);
    }

    /**
     * Student checks in via QR code.
     *
     * The QR code contains a token that maps to a specific attendance record.
     * The token expires after a short period.
     */
    public function checkInStudent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'qr_token' => ['required', 'string'],
        ]);

        $attendance = Attendance::where('qr_token', $validated['qr_token'])->first();

        if ($attendance === null) {
            return response()->json([
                'success' => false,
                'error' => 'invalid_or_expired_token',
            ], 400);
        }

        $attendance->markPresent($validated['qr_token']);

        return response()->json([
            'success' => true,
            'checked_in_at' => $attendance->checked_in_at?->toISOString(),
            'session_id' => $attendance->session?->getKey(),
        ]);
    }

    /**
     * Generate a QR code for student check-in.
     *
     * The QR token is a one-time token that maps to a specific attendance record.
     * It expires after a short period (default 15 minutes).
     */
    public function generateQrToken(TimetableSession $session): JsonResponse
    {
        $token = Str::random(40);

        $attendance = Attendance::where('attendable_type', TimetableSession::class)
            ->where('attendable_id', $session->id)
            ->first();

        if ($attendance === null) {
            $attendance = new Attendance([
                'attendable_type' => TimetableSession::class,
                'attendable_id' => $session->id,
            ]);
        }

        $attendance->qr_token = $token;
        $attendance->qr_expires_at = now()->addMinutes(15);
        $attendance->save();

        return response()->json([
            'success' => true,
            'qr_token' => $token,
            'expires_at' => $attendance->qr_expires_at?->toISOString(),
            'session_id' => $session->id,
        ]);
    }

    /**
     * Get attendance statistics for a session.
     */
    public function stats(TimetableSession $session): JsonResponse
    {
        $total = Attendance::where('attendable_type', TimetableSession::class)
            ->where('attendable_id', $session->id)
            ->count();

        $present = Attendance::where('attendable_type', TimetableSession::class)
            ->where('attendable_id', $session->id)
            ->where('present', true)
            ->count();

        $absent = $total - $present;

        $percentage = $total > 0 ? round(($present / $total) * 100) : 0;

        return response()->json([
            'success' => true,
            'session_id' => $session->id,
            'total' => $total,
            'present' => $present,
            'absent' => $absent,
            'percentage' => $percentage,
        ]);
    }
}
