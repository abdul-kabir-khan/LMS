<?php

declare(strict_types=1);

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Academics\Models\Attendance;
use App\Modules\Academics\Models\Certificate;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\Exam;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Finance\Services\FinanceService;
use App\Modules\Students\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Displays the student dashboard with fee statement, attendance, results, and certificates.
 */
final class StudentDashboardController extends Controller
{
    /**
     * Display the student dashboard.
     */
    public function index(FinanceService $finance): View|RedirectResponse
    {
        $user = Auth::user();

        if ($user === null) {
            return redirect()->route('login');
        }

        $student = Student::query()->where('user_id', $user->id)->first();

        if ($student === null) {
            return view('students.dashboard', [
                'recentResults' => collect(),
                'certificates' => collect(),
            ]);
        }

        $minAttendance = (int) config('institute.attendance_threshold_percent', 75);

        $recentResults = Exam::query()
            ->whereHas('markEntries', fn ($query) => $query->where('student_id', $student->id))
            ->with(['markEntries' => fn ($query) => $query->where('student_id', $student->id)])
            ->latest('id')
            ->take(10)
            ->get()
            ->map(function (Exam $exam) use ($student, $finance, $minAttendance): object {
                $markEntry = $exam->markEntries->first();

                $sessionId = $exam->session?->id;
                $batchId = $exam->session?->batch_id;

                $totalSessions = $sessionId === null ? 0 : Attendance::query()
                    ->where('attendable_type', TimetableSession::class)
                    ->where('attendable_id', $sessionId)
                    ->count();

                $presentSessions = $sessionId === null ? 0 : Attendance::query()
                    ->where('attendable_type', TimetableSession::class)
                    ->where('attendable_id', $sessionId)
                    ->where('present', true)
                    ->count();

                $attendancePercentage = $totalSessions > 0
                    ? (int) round(($presentSessions / $totalSessions) * 100)
                    : 0;

                $enrollment = $batchId === null ? null : Enrollment::query()
                    ->where('student_id', $student->id)
                    ->where('batch_id', $batchId)
                    ->first();

                $feesOutstanding = $enrollment === null ? 0 : $finance->outstandingPaisaFor($enrollment);

                $passedExam = $markEntry !== null && $markEntry->passed;
                $attendanceEligible = $attendancePercentage >= $minAttendance;
                $feesEligible = $feesOutstanding <= 0;

                return (object) [
                    'exam_title' => $exam->title,
                    'percentage' => $markEntry?->percentage,
                    'passed' => $passedExam,
                    'attendance_percentage' => $attendancePercentage,
                    'attendance_eligible' => $attendanceEligible,
                    'fees_outstanding' => $feesOutstanding,
                    'fees_eligible' => $feesEligible,
                    'final_result' => $passedExam && $attendanceEligible && $feesEligible,
                ];
            });

        $certificates = Certificate::where('student_id', $student->id)
            ->where('revoked_at', null)
            ->get();

        return view('students.dashboard', compact('recentResults', 'certificates'));
    }
}
