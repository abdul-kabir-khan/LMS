@extends('layouts.app')

@section('title', __('ui.applicant.status_heading') . ' · ' . config('app.name'))

@php
    use App\Modules\Admissions\Enums\ApplicationDocumentType;
    use App\Modules\Admissions\Enums\ApplicationStatus;
    use App\Modules\Admissions\Enums\DecisionOutcome;
    use Illuminate\Support\Facades\URL;
@endphp

@section('content')
    <div class="max-w-2xl">
        @if (session('status'))
            <p class="mb-6 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </p>
        @endif

        @if ($errors->any())
            <p class="mb-6 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                {{ $errors->first() }}
            </p>
        @endif

        <h1 class="text-3xl font-bold tracking-tight text-slate-900">{{ __('ui.applicant.status_heading') }}</h1>
        <p class="mt-3 text-base text-slate-600">
            {{ __('ui.applicant.status_intro', ['name' => $applicant?->first_name ?? $user->name]) }}
        </p>

        @if ($expiring->isNotEmpty())
            <section class="mt-6 rounded-xl bg-amber-50 p-4 text-amber-950">
                <h2 class="font-semibold">{{ __('assessment.due') }}</h2>
                <ul class="mt-2">
                    @foreach ($expiring as $document)
                        <li>{{ $document->document_type->getLabel() }} · {{ $document->expires_at->format('d M Y') }}</li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if ($notices->isNotEmpty())
            <details id="notices" class="mt-6 rounded-xl border border-slate-200 bg-white p-4" @if(request()->has('notices')) open @endif>
                <summary class="cursor-pointer font-semibold">
                    {{ __('assessment.notices') }}
                    @if ($notices->contains(fn($notice) => !$notice->read_at))
                        <span class="text-sm text-emerald-800">· {{ __('assessment.unread') }}</span>
                    @endif
                </summary>
                @foreach ($notices as $notice)
                    <div class="mt-3 border-t border-slate-200 pt-3 text-sm">
                        <time class="text-slate-600">{{ $notice->created_at->copy()->setTimezone($timezone)->format('d M Y H:i') }}</time>
                        <p>{{ __('assessment.email_'.substr($notice->kind, 9), ['batch' => $notice->batch_code]) }}</p>
                        @if (!$notice->read_at)
                            <form method="post" action="{{ route('applicant.notice.read', $notice) }}">
                                @csrf
                                <button class="min-h-11 text-emerald-800 underline">{{ __('assessment.read') }}</button>
                            </form>
                        @endif
                    </div>
                @endforeach
                {{ $notices->links() }}
            </details>
        @endif

        <dl class="mt-8 grid gap-4 rounded-xl border border-slate-200 bg-white p-6 sm:grid-cols-2">
            <div>
                <dt class="text-sm font-medium text-slate-500">{{ __('ui.applicant.email') }}</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $user->email }}</dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-slate-500">{{ __('ui.applicant.verification') }}</dt>
                <dd class="mt-1 text-sm font-medium text-emerald-700">{{ __('ui.applicant.verified') }}</dd>
            </div>
        </dl>

        @if ($student)
            @include('applicant.enrollments')
        @endif

        @if ($application !== null)
            <section class="mt-8 rounded-xl border border-slate-200 bg-white p-6">
                <h2 class="text-lg font-semibold text-slate-900">{{ __('admissions.application.status_heading') }}</h2>

                @if ($changedSinceLastView)
                    <p class="mt-3 inline-flex rounded-md bg-amber-50 px-3 py-1 text-sm font-medium text-amber-900">
                        {{ __('admissions.application.updated_since_last_visit') }}
                    </p>
                @endif

                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ __('admissions.application.course') }}</dt>
                        <dd class="text-end font-medium text-slate-900">{{ $application->course?->name }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ __('admissions.application.status_label') }}</dt>
                        <dd class="text-end font-medium text-slate-900">{{ $application->status->getLabel() }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ __('admissions.application.submitted_on') }}</dt>
                        <dd class="text-end font-medium text-slate-900">
                            {{ $application->submitted_at?->copy()->setTimezone($timezone)->toFormattedDateString() ?? __('admissions.application.not_submitted_yet') }}
                        </dd>
                    </div>
                </dl>

                {{-- What the applicant actually sent, and the one way to correct it
                    while the application is still under review. --}}
                <div class="mt-6 border-t border-slate-200 pt-6">
                    <h3 class="text-base font-semibold text-slate-900">{{ __('admissions.application.documents_section') }}</h3>

                    @if ($application->documents->isEmpty())
                        <p class="mt-2 text-sm text-slate-600">{{ __('admissions.application.documents_empty') }}</p>
                    @else
                        <ul class="mt-3 space-y-2 text-sm">
                            @foreach ($application->documents as $document)
                                <li class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-slate-500">{{ $document->document_type->getLabel() }}</span>
                                    <a href="{{ URL::temporarySignedRoute(
                                            'application-documents.download',
                                            now()->addMinutes(30),
                                            ['document' => $document->getKey()],
                                        ) }}"
                                       class="font-medium text-emerald-700 underline underline-offset-2">
                                        {{ $document->file?->original_name ?? __('admissions.application.file') }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($application->isAwaitingDecision())
                        <form method="POST" action="{{ route('applicant.documents.store', $application) }}"
                              enctype="multipart/form-data" class="mt-5 space-y-3">
                            @csrf
                            <p class="text-sm text-slate-600">{{ __('admissions.application.replace_hint') }}</p>

                            <div class="flex flex-wrap items-end gap-3">
                                <div>
                                    <label for="document_type" class="block text-sm font-medium text-slate-800">
                                        {{ __('admissions.application.document_type') }}
                                    </label>
                                    <select id="document_type" name="document_type" required
                                            class="mt-1 rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm">
                                        @foreach (ApplicationDocumentType::cases() as $type)
                                            <option value="{{ $type->value }}" @selected(old('document_type') === $type->value)>
                                                {{ $type->getLabel() }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <label for="document" class="block text-sm font-medium text-slate-800">{{ __('admissions.application.file') }}</label>
                                    <input id="document" name="document" type="file" required accept=".pdf,.jpg,.jpeg,.png"
                                           class="mt-1 block text-sm">
                                </div>

                                <button type="submit" class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                                    {{ __('admissions.application.replace_document') }}
                                </button>
                            </div>
                        </form>
                    @endif
                </div>

                {{-- The offer section is reusable in the review page. --}}
                @php($offer = $application->offer)
                @if ($offer !== null)
                    <div class="mt-6 border-t border-slate-200 pt-6">
                        <h3 class="text-base font-semibold text-slate-900">{{ __('admissions.offer.applicant_heading') }}</h3>
                        <dl class="mt-3 space-y-3 text-sm">
                            <div class="flex justify-between gap-4">
                                <dt class="text-slate-500">{{ __('admissions.offer.batch') }}</dt>
                                <dd class="text-end font-medium text-slate-900">{{ $offer->batch?->code ?? __('admissions.offer.batch_unknown') }}</dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-slate-500">{{ __('admissions.offer.starts_on') }}</dt>
                                <dd class="text-end font-medium text-slate-900">{{ $offer->batch?->start_date?->toFormattedDateString() }}</dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-slate-500">{{ __('admissions.offer.expires_at') }}</dt>
                                <dd class="text-end font-medium text-slate-900">{{ $offer->expires_at->copy()->setTimezone($timezone)->format('M j, Y, g:i A') }}</dd>
                            </div>
                        </dl>

                        @if ($offer->isPending())
                            <p class="mt-4 text-sm leading-relaxed text-slate-600">{{ __('admissions.offer.applicant_intro') }}</p>
                            {{-- The answer is confirmed on its own page: a decline is final. --}}
                            <div class="mt-4 flex flex-wrap gap-3">
                                <a href="{{ route('applicant.offer.confirm', ['offer' => $offer, 'answer' => 'accept']) }}" class="inline-flex rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800">
                                    {{ __('admissions.offer.accept') }}
                                </a>
                                <a href="{{ route('applicant.offer.confirm', ['offer' => $offer, 'answer' => 'decline']) }}" class="inline-flex rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                                    {{ __('admissions.offer.decline') }}
                                </a>
                            </div>
                        @elseif ($offer->isAccepted())
                            @if ($application->enrollment?->student !== null)
                                <p class="mt-4 text-sm text-emerald-700">
                                    {{ __('admissions.offer.enrolled_note', ['student_no' => $application->enrollment->student->student_no]) }}
                                </p>
                            @else
                                <p class="mt-4 text-sm text-emerald-700">{{ __('admissions.offer.accepted_note') }}</p>
                            @endif
                        @elseif ($offer->isDeclined())
                            <p class="mt-4 text-sm text-slate-600">{{ __('admissions.offer.declined_note') }}</p>
                        @else
                            <p class="mt-4 text-sm text-slate-600">{{ __('admissions.offer.expired_note') }}</p>
                            <p class="mt-2 text-sm text-slate-600">{{ __('admissions.offer.expired_recovery') }}</p>
                            <a href="{{ route('catalog.index') }}" class="mt-3 inline-flex rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                                {{ __('ui.applicant.browse_catalog') }}
                            </a>
                        @endif
                    </div>
                @elseif ($application->decision !== null)
                    {{-- A decided application with no offer still owes the applicant
                        the reason; the email already carries it. --}}
                    <div class="mt-6 border-t border-slate-200 pt-6">
                        <h3 class="text-base font-semibold text-slate-900">{{ __('admissions.application.decision_section') }}</h3>
                        <dl class="mt-3 space-y-3 text-sm">
                            <div class="flex justify-between gap-4">
                                <dt class="text-slate-500">{{ __('admissions.decision.reason') }}</dt>
                                <dd class="text-end font-medium text-slate-900">{{ $application->decision->reason_code->getLabel() }}</dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-slate-500">{{ __('admissions.application.decided_on') }}</dt>
                                <dd class="text-end font-medium text-slate-900">{{ $application->decision->decided_at->copy()->setTimezone($timezone)->toFormattedDateString() }}</dd>
                            </div>
                            @if (filled($application->decision->notes))
                                <div>
                                    <dt class="text-slate-500">{{ __('admissions.decision.notes') }}</dt>
                                    <dd class="mt-1 whitespace-pre-line text-slate-900">{{ $application->decision->notes }}</dd>
                                </div>
                            @endif
                        </dl>

                        {{-- A decision the applicant cannot act on is only half an answer. --}}
                        @if ($application->decision->decision === DecisionOutcome::Rejected)
                            <p class="mt-4 text-sm leading-relaxed text-slate-600">{{ __('admissions.decision.rejected_next_step') }}</p>
                            <a href="{{ route('applicant.application') }}" class="mt-3 inline-flex rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800">
                                {{ __('admissions.decision.apply_again') }}
                            </a>
                        @elseif ($application->decision->decision === DecisionOutcome::Approved)
                            <p class="mt-4 text-sm leading-relaxed text-slate-600">{{ __('admissions.decision.approved_waiting') }}</p>
                        @endif
                    </div>
                @elseif (in_array($application->status, [ApplicationStatus::Approved, ApplicationStatus::Rejected], true))
                    {{-- The status says decided but the decision row is missing. Say so
                        rather than leaving the applicant with a bare label. --}}
                    <div class="mt-6 border-t border-slate-200 pt-6">
                        <h3 class="text-base font-semibold text-slate-900">{{ __('admissions.application.decision_section') }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ __('admissions.application.decision_missing') }}</p>
                    </div>
                @endif
            </section>

            @if ($applications->count() > 1)
                <section class="mt-6 rounded-xl border border-slate-200 bg-white p-6">
                    <h2 class="text-lg font-semibold text-slate-900">{{ __('admissions.application.earlier_applications') }}</h2>
                    <ul class="mt-3 space-y-2 text-sm">
                        @foreach ($applications->skip(1) as $earlier)
                            <li class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-slate-900">{{ $earlier->course?->name }}</span>
                                <span class="text-slate-500">
                                    {{ $earlier->status->getLabel() }} ·
                                    {{ $earlier->submitted_at?->copy()->setTimezone($timezone)->toFormattedDateString() ?? __('admissions.application.not_submitted_yet') }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @else
            <section class="mt-8 rounded-xl border border-slate-200 bg-white p-6">
                <h2 class="text-lg font-semibold text-slate-900">{{ __('ui.applicant.application_heading') }}</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ __('ui.applicant.application_intro') }}</p>
                <div class="mt-4 flex flex-wrap gap-3">
                    <a href="{{ route('applicant.application') }}" class="inline-flex rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800">
                        {{ __('admissions.application.start_application') }}
                    </a>
                    <a href="{{ route('catalog.index') }}" class="inline-flex rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                        {{ __('ui.applicant.browse_catalog') }}
                    </a>
                </div>
            </section>
        @endif

        <form method="POST" action="{{ route('applicant.logout') }}" class="mt-8">
            @csrf
            <button type="submit" class="text-sm font-medium text-slate-600 hover:text-slate-900">{{ __('ui.applicant.sign_out') }}</button>
        </form>
    </div>
@endsection
