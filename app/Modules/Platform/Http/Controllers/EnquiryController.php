<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Academics\Notifications\NewEnquiryNotification;
use App\Modules\Platform\Enums\EnquiryStatus;
use App\Modules\Platform\Models\Enquiry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

/**
 * Handles the public contact form (FR-WEB-05) and FAQ pages.
 *
 * - POST /contact creates an enquiry record and notifies admissions.
 * - GET /contact shows the contact page.
 * - GET /faq shows the FAQ page.
 */
final class EnquiryController extends Controller
{
    /** Show the contact form. */
    public function create(): View
    {
        return view('platform::enquiry.create');
    }

    /** Handle the contact form submission. */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string'],
        ]);

        $enquiry = Enquiry::create(array_merge($validated, [
            'branch_id' => $request->user()?->branch_id,
            'status' => EnquiryStatus::New->value,
        ]));

        // Notify admissions staff (branch-scoped)
        $enquiry->load('branch');
        $admins = $enquiry->branch?->admins;
        if ($admins && $admins->isNotEmpty()) {
            foreach ($admins as $admin) {
                $admin->notify(new NewEnquiryNotification($enquiry));
            }
        }

        // Also send a quiet admin notification via the outbox so it appears
        // on the Integration Issues screen for follow-up.
        $enquiry->notifyNow(new NewEnquiryNotification($enquiry));

        return back()
            ->with('status', 'enquiry_sent')
            ->with('name', $validated['name']);
    }

    /** Show the FAQ page. */
    public function faq(): View
    {
        return view('platform::enquiry.faq');
    }
}
