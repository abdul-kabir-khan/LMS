@extends('layouts.app')

@section('title', __('ui.applicant.verify_heading').' · '.config('app.name'))

@section('content')
    <div class="max-w-xl">
        @if (session('status'))
            <p class="mb-6 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </p>
        @endif

        <h1 class="text-3xl font-bold tracking-tight text-slate-900">{{ __('ui.applicant.verify_heading') }}</h1>
        <p class="mt-3 text-base leading-relaxed text-slate-600">{{ __('ui.applicant.verify_intro', ['email' => auth()->user()?->email]) }}</p>

        <div class="mt-8 flex flex-wrap items-center gap-3">
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <button type="submit" class="rounded-md bg-emerald-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                    {{ __('ui.applicant.resend') }}
                </button>
            </form>

            <form method="POST" action="{{ route('applicant.logout') }}">
                @csrf
                <button type="submit" class="text-sm font-medium text-slate-600 hover:text-slate-900">{{ __('ui.applicant.sign_out') }}</button>
            </form>
        </div>
    </div>
@endsection
