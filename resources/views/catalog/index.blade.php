@extends('layouts.app')

@section('title', __('ui.catalog.title').' · '.config('app.name'))

@section('content')
    <header class="max-w-2xl">
        <p class="text-sm font-medium uppercase tracking-wide text-emerald-700">{{ __('ui.catalog.eyebrow') }}</p>
        <h1 class="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">{{ __('ui.catalog.heading') }}</h1>
        <p class="mt-4 text-base leading-relaxed text-slate-600">
            {{ __('ui.catalog.intro', ['branch' => $branch->name]) }}
        </p>
    </header>

    <form action="{{ route('catalog.index') }}" method="get" class="mt-8 flex flex-wrap items-end gap-4">
        @foreach($options as $key => $choices)
            <label class="grid min-w-36 flex-1 gap-2 text-sm font-medium">
                {{ __('public.filters.'.$key) }}
                <select name="{{ $key }}" class="w-full rounded-lg border border-slate-300 bg-white p-3">
                    <option value="">{{ __('public.all') }}</option>
                    @foreach($choices as $value => $label)
                        <option value="{{ $value }}" @selected((string)request($key) === (string)$value)>{{ ucfirst((string)$label) }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-3 text-sm font-medium text-white">{{ __('public.filter') }}</button>
        <a class="py-3 text-sm text-emerald-800 underline" href="{{ route('catalog.index') }}">{{ __('public.reset') }}</a>
    </form>

    @if ($courses->isEmpty())
        <p class="mt-10 rounded-xl border border-slate-200 bg-white p-6 text-slate-600">
            {{ __('ui.catalog.empty') }}
        </p>
    @else
        <ul class="mt-10 grid gap-6 sm:grid-cols-2" role="list">
            @foreach ($courses as $course)
                <li class="flex flex-col rounded-xl border border-slate-200 bg-white p-6">
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="text-lg font-semibold text-slate-900">{{ $course->name }}</h2>
                        <span class="rounded-md bg-slate-100 px-2 py-1 text-xs font-medium text-slate-700">{{ $course->code }}</span>
                    </div>

                    <p class="mt-1 text-sm text-slate-500">{{ $course->program?->name }}</p>

                    <dl class="mt-4 flex flex-wrap gap-x-6 gap-y-2 text-sm text-slate-600">
                        <div>
                            <dt class="sr-only">{{ __('ui.catalog.duration') }}</dt>
                            <dd>{{ trans_choice('ui.catalog.weeks', $course->duration_weeks, ['count' => $course->duration_weeks]) }}</dd>
                        </div>
                        <div>
                            <dt class="sr-only">{{ __('ui.catalog.sessions') }}</dt>
                            <dd>{{ trans_choice('ui.catalog.sessions_count', $course->sessions_count, ['count' => $course->sessions_count]) }}</dd>
                        </div>
                        <div>
                            <dt class="sr-only">{{ __('ui.catalog.fee') }}</dt>
                            <dd class="font-medium text-slate-900">{{ $course->feeTotal()->format() }}</dd>
                        </div>
                    </dl>

                    <a href="{{ route('catalog.show', ['slug' => $course->slug]) }}"
                       class="mt-6 inline-flex w-fit rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                        {{ __('ui.catalog.view') }}
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
