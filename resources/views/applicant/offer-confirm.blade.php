@extends('layouts.app')

@section('title', __('admissions.offer.confirm.title') . ' · ' . config('app.name'))

@section('content')
    <div class="max-w-2xl">
        <h1 class="text-3xl font-bold tracking-tight text-slate-900">{{ __('admissions.offer.confirm.title') }}</h1>
        <p class="mt-3 text-base leading-relaxed text-slate-600">
            {{ __($answer === 'accept' ? 'admissions.offer.confirm.accept_body' : 'admissions.offer.confirm.decline_body') }}
        </p>

        <dl class="mt-8 grid gap-4 rounded-xl border border-slate-200 bg-white p-6 sm:grid-cols-3">
            <div>
                <dt class="text-sm font-medium text-slate-500">{{ __('admissions.offer.batch') }}</dt>
                <dd class="mt-1 text-sm font-medium text-slate-900">{{ $offer->batch?->code ?? __('admissions.offer.batch_unknown') }}</dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-slate-500">{{ __('admissions.offer.starts_on') }}</dt>
                <dd class="mt-1 text-sm font-medium text-slate-900">{{ $offer->batch?->start_date?->toFormattedDateString() }}</dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-slate-500">{{ __('admissions.offer.expires_at') }}</dt>
                <dd class="mt-1 text-sm font-medium text-slate-900">
                    {{ $offer->expires_at->copy()->setTimezone($timezone)->format('M j, Y, g:i A') }}
                </dd>
            </div>
        </dl>

        <div class="mt-8 flex flex-wrap items-center gap-3">
            <form method="POST" action="{{ route($answer === 'accept' ? 'applicant.offer.accept' : 'applicant.offer.decline', $offer) }}">
                @csrf
                <button type="submit" class="{{ $answer === 'accept' ? 'bg-emerald-700 hover:bg-emerald-800' : 'bg-rose-700 hover:bg-rose-800' }} inline-flex rounded-md px-4 py-2 text-sm font-medium text-white">
                    {{ __($answer === 'accept' ? 'admissions.offer.confirm.confirm_accept' : 'admissions.offer.confirm.confirm_decline') }}
                </button>
            </form>

            <a href="{{ route('applicant.status') }}" class="inline-flex rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                {{ __('admissions.offer.confirm.cancel') }}
            </a>
        </div>
    </div>
@endsection
