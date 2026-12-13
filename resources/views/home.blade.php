@extends('layouts.app')

@section('title', __('ui.home.title').' · '.config('app.name'))

@section('content')
<div class="grid items-center gap-10 py-4 md:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] md:py-14">
    <section>
        <p class="text-sm font-semibold uppercase tracking-widest text-emerald-700">{{ __('ui.home.eyebrow') }}</p>
        <h1 class="mt-4 max-w-xl text-4xl font-bold tracking-tight text-slate-900 sm:text-5xl">{{ __('ui.home.heading') }}</h1>
        <p class="mt-6 max-w-xl text-lg leading-relaxed text-slate-600">{{ __('ui.home.intro') }}</p>
        <div class="mt-8 flex flex-wrap items-center gap-5">
            <a href="{{ route('catalog.index') }}" class="rounded-lg bg-emerald-700 px-5 py-3 font-semibold text-white hover:bg-emerald-800">{{ __('ui.home.browse_courses') }}</a>
            @guest
                <a href="{{ route('login') }}" class="text-sm font-medium text-emerald-800 underline underline-offset-4">{{ __('public.track') }}</a>
            @endguest
        </div>
    </section>
    <aside class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <h2 class="text-xl font-bold">{{ __('public.start') }}</h2>
        <ol class="mt-5 space-y-5">
            @foreach(__('public.steps') as $step)
                <li class="flex items-center gap-4">
                    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-emerald-50 text-sm font-bold text-emerald-800">{{ $loop->iteration }}</span>
                    <span class="text-slate-700">{{ $step }}</span>
                </li>
            @endforeach
        </ol>
        <a href="{{ route('faq') }}" class="mt-7 block border-t border-slate-200 pt-5 font-medium text-emerald-800 hover:underline">{{ __('public.faq') }}</a>
    </aside>
</div>
@endsection
