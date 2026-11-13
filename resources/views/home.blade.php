@extends('layouts.app')

@section('title', __('ui.home.title').' · '.config('app.name'))

@section('content')
    <div class="grid gap-10 md:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <section>
            <p class="text-sm font-medium uppercase tracking-wide text-emerald-700">{{ __('ui.home.eyebrow') }}</p>

            <h1 class="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
                {{ __('ui.home.heading') }}
            </h1>

            <p class="mt-4 max-w-prose text-base leading-relaxed text-slate-600">
                {{ __('ui.home.intro') }}
            </p>

            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ route('catalog.index') }}" class="rounded-md bg-emerald-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                    {{ __('ui.home.browse_courses') }}
                </a>
                <a href="{{ url('/admin') }}" class="rounded-md border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                    {{ __('ui.home.staff_login') }}
                </a>
                <a href="{{ route('health') }}" class="rounded-md border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                    {{ __('ui.home.health') }}
                </a>
            </div>
        </section>

        <aside class="rounded-xl border border-slate-200 bg-white p-6">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">
                {{ __('ui.home.status_heading') }}
            </h2>

            <dl class="mt-4 space-y-4 text-sm">
                <div>
                    <dt class="font-medium text-slate-900">{{ __('ui.home.staff_portal') }}</dt>
                    <dd class="text-slate-600">{{ __('ui.home.staff_portal_state') }}</dd>
                </div>
                <div>
                    <dt class="font-medium text-slate-900">{{ __('ui.home.student_portal') }}</dt>
                    <dd class="text-slate-600">{{ __('ui.home.student_portal_state') }}</dd>
                </div>
                <div>
                    <dt class="font-medium text-slate-900">{{ __('ui.home.public_site') }}</dt>
                    <dd class="text-slate-600">{{ __('ui.home.public_site_state') }}</dd>
                </div>
            </dl>
        </aside>
    </div>
@endsection
