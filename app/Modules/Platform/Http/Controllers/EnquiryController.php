<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Academics\Notifications\NewEnquiryNotification;
use App\Modules\Platform\Enums\EnquiryStatus;
use App\Modules\Platform\Models\Enquiry;
use App\Modules\Platform\Support\LaunchBranch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

final class EnquiryController
{
    public function create(): View
    {
        return view('platform.enquiry.create');
    }

    public function store(Request $request, LaunchBranch $launch): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $branch = $launch->current();
        $enquiry = Enquiry::create($validated + [
            'branch_id' => $branch->id,
            'status' => EnquiryStatus::New,
        ]);

        $staff = $branch->users()->where('status', 'active')->role(['admission_officer', 'branch_admin'])->get();
        if ($staff->isEmpty()) {
            $staff = $branch->users()->where('status', 'active')->role('super_admin')->get();
        }
        Notification::send($staff, new NewEnquiryNotification($enquiry));

        return redirect()->route('contact.create')->with('status', __('public.contact.sent'));
    }

    public function faq(): View
    {
        return view('platform.enquiry.faq');
    }
}
