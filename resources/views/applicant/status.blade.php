@extends('layouts.app')

@section('title', __('ui.applicant.status_heading').' · '.config('app.name'))

@section('content')
    <div class="max-w-2xl">
        @if (session('status'))
            <p class="mb-6 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </p>
        @endif

        <h1 class="text-3xl font-bold tracking-tight text-slate-900">{{ __('ui.applicant.status_heading') }}</h1>
        <p class="mt-3 text-base text-slate-600">
            {{ __('ui.applicant.status_intro', ['name' => $applicant?->first_name ?? $user->name]) }}
        </p>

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

        @if ($application !== null)
            <section class="mt-8 rounded-xl border border-slate-200 bg-white p-6">
                <h2 class="text-lg font-semibold text-slate-900">{{ __('admissions.application.status_heading') }}</h2>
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
                            {{ $application->submitted_at?->toFormattedDateString() ?? __('admissions.application.not_submitted_yet') }}
                        </dd>
                    </div>
                </dl>
            </section>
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
