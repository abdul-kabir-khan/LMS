<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Academics\Services\StudentAttendance;
use App\Modules\Admissions\Models\Applicant;
use App\Modules\Admissions\Models\Application;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Enums\RefundStatus;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Learning\Services\LearningService;
use App\Modules\Platform\Models\NotificationDelivery;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\DocumentReminders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApplicantStatusController
{
    public function read(Request $request, int $notice): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isActive(), 403);
        $item = NotificationDelivery::query()->where('user_id', $user->id)
            ->where('branch_id', $user->branch_id)->whereNotNull('batch_code')->findOrFail($notice);
        if (! $item->read_at) {
            $item->update(['read_at' => now()]);
        }

        return back();
    }

    public function __invoke(Request $request): View
    {
        $user = $request->user();

        abort_unless($user->isActive(), 403);
        $applicant = Applicant::query()->where('user_id', $user?->id)->first();

        // Every application, not just the newest: a re-application must not hide
        // the one before it.
        $applications = Application::query()
            ->where('applicant_user_id', $user?->id)
            ->with(['course', 'offer.batch', 'decision', 'documents.file'])
            ->latest('id')
            ->get();

        /** @var Application|null $application */
        $application = $applications->first();

        // Something happened since the applicant last looked at this page. A first
        // visit has nothing to compare against, so it never claims an update.
        $changedSinceLastView = $application !== null
            && $application->applicant_viewed_at !== null
            && $application->updated_at?->gt($application->applicant_viewed_at);

        if ($application !== null) {
            // Query builder on purpose: save() would bump `updated_at` and make the
            // page look changed again on the next visit.
            Application::query()
                ->whereKey($application->getKey())
                ->update(['applicant_viewed_at' => now()]);
        }

        // Conversion links the existing account. Never infer ownership from a name or email.
        $student = Student::query()
            ->where('user_id', $user->id)
            ->where('branch_id', $user->branch_id)
            ->with(['enrollments.batch.course', 'enrollments.result', 'enrollments.certificate'])
            ->first();

        $invoices = $student === null ? collect() : Invoice::query()
            ->where('branch_id', $student->branch_id)
            ->whereIn('enrollment_id', $student->enrollments->modelKeys())
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Paid])
            ->with(['installments', 'payments.receipts.refund'])
            ->withSum('payments', 'amount_paisa')
            ->withSum([
                'refunds as approved_refunds_paisa' => fn ($query) => $query->where('refunds.status', RefundStatus::Approved),
            ], 'refunds.amount_paisa')
            ->latest('id')
            ->get()
            ->groupBy('enrollment_id');

        $learning = app(LearningService::class);
        $available = $student?->enrollments->filter(fn ($entry) => $learning->courseUrl($entry) !== null)->modelKeys() ?? [];
        $snapshots = $learning->latestSnapshots($student?->enrollments->modelKeys() ?? []);

        return view('applicant.status', [
            'availableCourses' => $available,
            'snapshots' => $snapshots,
            'expiring' => $student?->branch?->is_active
                ? app(DocumentReminders::class)->due($student->branch)->where('student_id', $student->id)->orderBy('expires_at')->get()
                : collect(),
            'notices' => NotificationDelivery::query()->where('user_id', $user->id)
                ->where('branch_id', $user->branch_id)->whereNotNull('batch_code')
                ->latest('id')->simplePaginate(5, ['*'], 'notices')->fragment('notices'),
            'attendance' => $student ? app(StudentAttendance::class)->overview($student) : [],
            'student' => $student,
            'invoices' => $invoices,
            'user' => $user,
            'applicant' => $applicant,
            'application' => $application,
            'applications' => $applications,
            'changedSinceLastView' => (bool) $changedSinceLastView,
            // Timestamps are stored in UTC; the applicant sees them on their own clock.
            'timezone' => $user->timezone ?? config('app.timezone'),
        ]);
    }
}
