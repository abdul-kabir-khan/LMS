<?php

declare(strict_types=1);

namespace App\Modules\Academics\Http\Controllers;

use App\Modules\Academics\Models\Attendance;
use App\Modules\Academics\Models\Certificate;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\Exam;
use App\Modules\Academics\Models\MarkEntry;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Finance\Services\FinanceService;
use App\Modules\Students\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;

/**
 * Handles certificate issuance, verification, and revocation.
 */
final class CertificateController extends Controller
{
    /**
     * Issue a certificate to a student for an exam result.
     *
     * Checks eligibility (passed exam + attendance + fees) before issuing.
     */
    public function issue(Request $request, Exam $exam, Student $student): JsonResponse
    {
        $markEntry = MarkEntry::where('exam_id', $exam->id)
            ->where('student_id', $student->id)
            ->first();

        if ($markEntry === null) {
            return response()->json([
                'success' => false,
                'error' => 'no_exam_result',
            ], 400);
        }

        [$attendancePercentage, $minAttendance] = $this->attendanceFor($exam);
        $feesOutstanding = $this->outstandingFeesFor($exam, (int) $student->id);

        $passedExam = $markEntry->passed;
        $attendanceEligible = $attendancePercentage >= $minAttendance;
        $feesEligible = $feesOutstanding <= 0;

        if (! $passedExam || ! $attendanceEligible || ! $feesEligible) {
            $reasons = [];
            if (! $passedExam) {
                $reasons[] = 'exam_not_passed';
            }
            if (! $attendanceEligible) {
                $reasons[] = 'attendance_below_threshold';
            }
            if (! $feesEligible) {
                $reasons[] = 'fees_outstanding';
            }

            return response()->json([
                'success' => false,
                'error' => 'ineligible',
                'reasons' => $reasons,
            ], 400);
        }

        // Check if certificate already exists
        $existing = Certificate::where('student_id', $student->id)
            ->where('exam_id', $exam->id)
            ->where('revoked_at', null)
            ->first();

        if ($existing !== null) {
            return response()->json([
                'success' => true,
                'certificate' => $existing,
                'already_issued' => true,
            ]);
        }

        // Generate serial number and verification code
        $serial = 'CRT-'.strtoupper(Str::random(8));
        $verificationCode = strtoupper(Str::random(10));

        $certificate = Certificate::create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'serial_number' => $serial,
            'template_version' => '1.0',
            'issued_at' => now(),
            'verification_code' => $verificationCode,
        ]);

        return response()->json([
            'success' => true,
            'certificate' => $certificate,
            'already_issued' => false,
        ]);
    }

    /**
     * Verify a certificate publicly.
     */
    public function verify(string $serial): JsonResponse
    {
        $certificate = Certificate::where('serial_number', $serial)
            ->where('revoked_at', null)
            ->first();

        if ($certificate === null) {
            return response()->json([
                'success' => false,
                'error' => 'invalid_or_revoked',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'student_name' => $certificate->student?->fullName(),
            'exam_title' => $certificate->exam?->title,
            'issued_at' => $certificate->issued_at->toISOString(),
            'valid' => true,
        ]);
    }

    /**
     * Revoke a certificate.
     *
     * Mark the certificate as revoked and invalidate the verification link.
     */
    public function revoke(Request $request, Certificate $certificate): JsonResponse
    {
        $certificate->forceFill(['revoked_at' => now()])->save();

        return response()->json([
            'success' => true,
            'certificate_id' => $certificate->id,
            'revoked' => true,
        ]);
    }

    /**
     * Attendance percentage for the exam's session and the configured threshold.
     *
     * @return array{0: int, 1: int}
     */
    private function attendanceFor(Exam $exam): array
    {
        $minAttendance = (int) config('institute.attendance_threshold_percent', 75);

        $sessionId = $exam->session?->id;

        if ($sessionId === null) {
            return [0, $minAttendance];
        }

        $totalSessions = Attendance::where('attendable_type', TimetableSession::class)
            ->where('attendable_id', $sessionId)
            ->count();

        $presentSessions = Attendance::where('attendable_type', TimetableSession::class)
            ->where('attendable_id', $sessionId)
            ->where('present', true)
            ->count();

        $percentage = $totalSessions > 0
            ? (int) round(($presentSessions / $totalSessions) * 100)
            : 0;

        return [$percentage, $minAttendance];
    }

    /** Outstanding fees for the student's enrollment in the exam's batch, in paisa. */
    private function outstandingFeesFor(Exam $exam, int $studentId): int
    {
        $batchId = $exam->session?->batch_id;

        if ($batchId === null) {
            return 0;
        }

        $enrollment = Enrollment::where('student_id', $studentId)
            ->where('batch_id', $batchId)
            ->first();

        if ($enrollment === null) {
            return 0;
        }

        return app(FinanceService::class)->outstandingPaisaFor($enrollment);
    }
}
