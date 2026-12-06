<?php

declare(strict_types=1);

namespace App\Modules\Instructors\Http\Controllers;

use App\Modules\Academics\Models\Attendance;
use App\Modules\Academics\Models\Exam;
use App\Modules\Academics\Models\MarkEntry;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Students\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Displays the instructor dashboard with session roster and marks entry.
 */
final class InstructorDashboardController extends Controller
{
    /**
     * Display the instructor dashboard.
     */
    public function index(): View
    {
        $instructor = Auth::user();

        $todaySessions = TimetableSession::query()
            ->when($instructor !== null, fn ($query) => $query->whereHas(
                'batch',
                fn ($batch) => $batch->where('instructor_id', $instructor->id),
            ))
            ->whereDate('date', today())
            ->get();

        $availableExams = Exam::query()
            ->when($instructor !== null, fn ($query) => $query->whereHas(
                'session.batch',
                fn ($batch) => $batch->where('instructor_id', $instructor->id),
            ))
            ->get();

        $totalSessions = Attendance::query()
            ->where('attendable_type', TimetableSession::class)
            ->when($instructor !== null, fn ($query) => $query->whereHas(
                'session.batch',
                fn ($batch) => $batch->where('instructor_id', $instructor->id),
            ))
            ->count();

        $presentSessions = Attendance::query()
            ->where('attendable_type', TimetableSession::class)
            ->where('present', true)
            ->when($instructor !== null, fn ($query) => $query->whereHas(
                'session.batch',
                fn ($batch) => $batch->where('instructor_id', $instructor->id),
            ))
            ->count();

        $overallAttendance = $totalSessions > 0
            ? (int) round(($presentSessions / $totalSessions) * 100)
            : 0;

        /** @var Collection<int, Student> $students */
        $students = collect();

        return view('instructors.dashboard', [
            'todaySessions' => $todaySessions,
            'availableExams' => $availableExams,
            'overallAttendance' => $overallAttendance,
            'students' => $students,
        ]);
    }

    /**
     * Enter marks for students in an exam.
     */
    public function enterMarks(Request $request): JsonResponse
    {
        /** @var array{exam_id: int, marks: array<int|string, int>} $validated */
        $validated = $request->validate([
            'exam_id' => ['required', 'exists:exams,id'],
            'marks' => ['required', 'array'],
            'marks.*' => ['integer', 'min:0', 'max:100'],
        ]);

        $exam = Exam::query()->findOrFail($validated['exam_id']);

        foreach ($validated['marks'] as $studentId => $scoredMarks) {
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
        }

        return response()->json([
            'success' => true,
            'marked' => count($validated['marks']),
            'exam_title' => $exam->title,
        ]);
    }
}
