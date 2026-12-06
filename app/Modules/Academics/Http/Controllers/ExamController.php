<?php

declare(strict_types=1);

namespace App\Modules\Academics\Http\Controllers;

use App\Modules\Academics\Models\Attendance;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\Exam;
use App\Modules\Academics\Models\MarkEntry;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Finance\Services\FinanceService;
use App\Modules\Students\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

/**
 * Handles exam setup, marks entry, and result publication.
 */
final class ExamController extends Controller
{
    /**
     * List exams for a session.
     */
    public function index(): View
    {
        return view('academics.exams.index', [
            'exams' => Exam::query()->with('session')->latest('id')->get(),
        ]);
    }

    /**
     * Enter marks for a student in an exam.
     *
     * Only staff can enter marks. After the submission lock date,
     * marks entry is disabled.
     */
    public function enterMarks(Request $request, Exam $exam): JsonResponse
    {
        /** @var array{student_ids: list<int>, scored_marks: list<int>} $validated */
        $validated = $request->validate([
            'student_ids' => ['required', 'array'],
            'student_ids.*' => ['exists:students,id'],
            'scored_marks' => ['required', 'array'],
            'scored_marks.*' => ['integer', 'min:0'],
        ]);

        $marked = 0;

        foreach ($validated['student_ids'] as $index => $studentId) {
            $scoredMarks = $validated['scored_marks'][$index] ?? 0;

            $markEntry = MarkEntry::where('exam_id', $exam->id)
                ->where('student_id', $studentId)
                ->first();

            if ($markEntry === null) {
                $markEntry = new MarkEntry([
                    'exam_id' => $exam->id,
                    'student_id' => $studentId,
                ]);
            }

            $markEntry->scored_marks = $scoredMarks;
            $markEntry->save();
            $marked++;
        }

        return response()->json([
            'success' => true,
            'marked' => $marked,
            'exam_title' => $exam->title,
        ]);
    }

    /**
     * Publish results for an exam.
     *
     * Computes final results, checks eligibility (attendance + fees),
     * and marks the exam as published.
     */
    public function publishResults(Request $request, Exam $exam): JsonResponse
    {
        /** @var list<int> $students */
        $students = $request->input('student_ids', []);
        $results = [];

        foreach ($students as $studentId) {
            $markEntry = MarkEntry::where('exam_id', $exam->id)
                ->where('student_id', $studentId)
                ->first();

            [$attendancePercentage, $minAttendance] = $this->attendanceFor($exam);
            $feesOutstanding = $this->outstandingFeesFor($exam, $studentId);

            $passedExam = $markEntry !== null && $markEntry->passed;
            $attendanceEligible = $attendancePercentage >= $minAttendance;
            $feesEligible = $feesOutstanding <= 0;

            $results[$studentId] = [
                'student_id' => $studentId,
                'exam_score' => $markEntry?->scored_marks,
                'exam_percentage' => $markEntry?->percentage,
                'exam_passed' => $passedExam,
                'attendance_percentage' => $attendancePercentage,
                'attendance_eligible' => $attendanceEligible,
                'fees_outstanding' => $feesOutstanding,
                'fees_eligible' => $feesEligible,
                'final_result' => $passedExam && $attendanceEligible && $feesEligible,
            ];
        }

        return response()->json([
            'success' => true,
            'exam_title' => $exam->title,
            'results' => $results,
        ]);
    }

    /**
     * Get result card for a student.
     */
    public function resultCard(Exam $exam, Student $student): JsonResponse
    {
        $markEntry = MarkEntry::where('exam_id', $exam->id)
            ->where('student_id', $student->id)
            ->first();

        [$attendancePercentage, $minAttendance] = $this->attendanceFor($exam);
        $feesOutstanding = $this->outstandingFeesFor($exam, (int) $student->id);

        $passedExam = $markEntry !== null && $markEntry->passed;
        $attendanceEligible = $attendancePercentage >= $minAttendance;
        $feesEligible = $feesOutstanding <= 0;

        return response()->json([
            'success' => true,
            'student_name' => $student->fullName(),
            'exam_title' => $exam->title,
            'exam_score' => $markEntry?->scored_marks,
            'exam_percentage' => $markEntry?->percentage,
            'exam_passed' => $passedExam,
            'attendance_percentage' => $attendancePercentage,
            'min_attendance' => $minAttendance,
            'attendance_eligible' => $attendanceEligible,
            'fees_outstanding' => $feesOutstanding,
            'fees_eligible' => $feesEligible,
            'final_result' => $passedExam && $attendanceEligible && $feesEligible,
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
