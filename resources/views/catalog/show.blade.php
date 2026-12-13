@extends('layouts.app')

@section('title', $course->name.' · '.config('app.name'))

@section('content')
    <a href="{{ route('catalog.index') }}" class="text-sm font-medium text-emerald-700 hover:text-emerald-800">
        &larr; {{ __('ui.catalog.back') }}
    </a>

    <header class="mt-4 max-w-3xl">
        <p class="text-sm font-medium uppercase tracking-wide text-emerald-700">{{ $course->program?->name }}</p>
        <h1 class="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">{{ $course->name }}</h1>
        <p class="mt-2 text-sm text-slate-500">{{ $course->code }} · {{ $branch->name }}</p>
    </header>

    <div class="mt-8 grid gap-8 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <section>
            <h2 class="text-lg font-semibold text-slate-900">{{ __('ui.catalog.syllabus') }}</h2>
            <div class="mt-3 whitespace-pre-line text-base leading-relaxed text-slate-700">
                {{ $course->syllabus ?: __('ui.catalog.no_syllabus') }}
            </div>
            <h2 class="mt-8 text-lg font-semibold">{{ __('public.batches') }}</h2>
            @forelse($batches as $batch)
                <div class="mt-3 rounded-xl border border-slate-200 bg-white p-4">
                    <p class="font-semibold">{{ $batch->code }} · {{ $batch->mode->getLabel() }}</p>
                    <p>{{ $batch->start_date->format('d M Y') }} @if($batch->end_date) – {{ $batch->end_date->format('d M Y') }} @endif</p>
                    @if($batch->instructor)
                        <p>{{ __('public.instructor', ['name' => $batch->instructor->name]) }}</p>
                    @endif
                    @if($batch->remainingSeats() !== null)
                        <p class="text-emerald-800">{{ __('public.seats', ['count' => $batch->remainingSeats()]) }}</p>
                    @endif
                </div>
            @empty
                <a class="mt-3 inline-block text-emerald-800 underline" href="{{ route('contact.create') }}">{{ __('public.ask_dates') }}</a>
            @endforelse
        </section>

        <aside class="h-fit rounded-xl border border-slate-200 bg-white p-6">
            <dl class="space-y-4 text-sm">
                <div>
                    <dt class="font-medium text-slate-900">{{ __('ui.catalog.fee') }}</dt>
                    <dd class="text-slate-600">{{ $course->feeTotal()->format() }}</dd>
                </div>
                <div>
                    <dt class="font-medium text-slate-900">{{ __('ui.catalog.duration') }}</dt>
                    <dd class="text-slate-600">{{ trans_choice('ui.catalog.weeks', $course->duration_weeks, ['count' => $course->duration_weeks]) }}</dd>
                </div>
                <div>
                    <dt class="font-medium text-slate-900">{{ __('ui.catalog.sessions') }}</dt>
                    <dd class="text-slate-600">{{ trans_choice('ui.catalog.sessions_count', $course->sessions_count, ['count' => $course->sessions_count]) }}</dd>
                </div>
                <div>
                    <dt class="font-medium text-slate-900">{{ __('ui.catalog.mode') }}</dt>
                    <dd class="text-slate-600">{{ $course->mode->getLabel() }}</dd>
                </div>
                @if ($course->level)
                    <div>
                        <dt class="font-medium text-slate-900">{{ __('ui.catalog.level') }}</dt>
                        <dd class="text-slate-600">{{ ucfirst($course->level) }}</dd>
                    </div>
                @endif
            </dl>

            <a href="{{ route('applicant.application', ['course' => $course->id]) }}" class="mt-6 inline-flex w-full items-center justify-center rounded-md bg-emerald-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                {{ __('ui.catalog.apply') }}
            </a>
        </aside>
    </div>
@endsection
