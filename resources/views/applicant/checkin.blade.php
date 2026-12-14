@extends('layouts.app')
@section('title', __('attendance.check_in'))
@section('content')
    <div class="mx-auto max-w-md rounded-xl border border-slate-200 bg-white p-6">
        <h1 class="text-xl font-bold">{{ $batch->course?->name }}</h1>
        <p class="my-4">{{ $batch->code }} · {{ $slot->date->format('d M Y') }} · {{ substr($slot->starts_at,0,5) }}</p>
        @if ($done)
            <p role="status">{{ __('attendance.checked_in') }}</p>
        @else
            <form method="post" action="{{ $url }}">
                @csrf
                <button class="min-h-11 rounded-lg bg-emerald-800 px-4 py-2 font-semibold text-white">{{ __('attendance.check_in') }}</button>
            </form>
        @endif
    </div>
@endsection
