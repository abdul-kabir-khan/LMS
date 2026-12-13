@extends('layouts.app')
@section('title', __('attendance.sessions'))
@section('content')
<div class="mx-auto max-w-3xl">
    @include('teaching.header')
    <form class="my-6 flex flex-wrap items-end gap-3">
        <label class="grid gap-1 text-sm font-medium">{{ __('attendance.choose') }}
            <input class="min-h-11 rounded-lg border border-slate-300 bg-white px-3" name="day" type="date" value="{{ $day }}" required>
        </label>
        <button class="min-h-11 rounded-lg bg-emerald-800 px-4 text-sm font-semibold text-white">{{ __('attendance.go') }}</button>
        <a class="p-3 text-sm text-emerald-800 underline" href="{{ route('filament.teaching.home') }}">{{ __('attendance.today') }}</a>
    </form>
    @foreach ($sessions as $slot)
        <a class="mb-3 block rounded-xl border border-slate-200 bg-white p-5 shadow-sm hover:border-emerald-700" href="{{ route('filament.teaching.roster', $slot) }}">
            <div class="flex flex-wrap justify-between gap-2 text-sm font-semibold text-emerald-800">
                <span>{{ substr($slot->starts_at, 0, 5) }} – {{ substr($slot->ends_at, 0, 5) }}</span>
                <span>{{ $slot->status->getLabel() }}</span>
            </div>
            <h2 class="mt-2 text-lg font-semibold">{{ $slot->batch->course?->name }}</h2>
            <p class="mt-1 text-sm text-slate-600">{{ $slot->batch->code }} · {{ $slot->batch->branch->name }} · {{ $slot->room ?: $slot->mode->getLabel() }}</p>
        </a>
    @endforeach
    @if ($sessions->isEmpty())
        <p class="rounded-xl border border-slate-200 bg-white p-5">{{ __('attendance.empty') }}</p>
    @endif
    @if ($next)
        <a class="mt-5 inline-block py-2 font-medium text-emerald-800 underline" href="{{ route('filament.teaching.home', ['day' => $next->date->toDateString()]) }}">{{ __('attendance.next', ['date' => $next->date->format('d M Y')]) }}</a>
    @endif
</div>
@endsection
