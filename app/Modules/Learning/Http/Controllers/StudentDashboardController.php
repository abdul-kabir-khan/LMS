<?php

declare(strict_types=1);

namespace App\Modules\Learning\Http\Controllers;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Services\LearningService;
use App\Modules\Students\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Displays the student dashboard with course enrollments and Moodle deep links.
 *
 * Shows each enrollment with a deep link into the mapped Moodle course
 * via OIDC single sign-on (no second login required).
 */
final class StudentDashboardController extends Controller
{
    /**
     * Display the student dashboard.
     *
     * Lists all active enrollments for the authenticated student
     * with deep links into corresponding Moodle courses.
     */
    public function index(LearningService $learningService): View|RedirectResponse
    {
        $user = Auth::user();

        if ($user === null) {
            return redirect()->route('login');
        }

        $student = Student::query()->where('user_id', $user->id)->first();

        $enrollments = $student === null
            ? collect()
            : Enrollment::where('student_id', $student->id)
                ->where('status', 'active')
                ->with(['batch', 'student'])
                ->get();

        return view('learning.student-dashboard', [
            'enrollments' => $enrollments,
            'learningService' => $learningService,
        ]);
    }
}
