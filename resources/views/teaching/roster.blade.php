@extends('layouts.app')
@section('title', __('attendance.title').' · '.$session->batch->code)
@section('content')
<div class="mx-auto max-w-3xl">
    @include('teaching.header')
    <a class="my-3 inline-block text-sm text-emerald-800 underline" href="{{ route('filament.teaching.home', ['day' => $session->date->toDateString()]) }}">← {{ __('attendance.back', ['date' => $session->date->format('d M Y')]) }}</a>
    <h2 class="text-xl font-bold">{{ $session->batch->course?->name }}</h2>
    <p class="mb-5 mt-1 text-sm text-slate-600">{{ $session->batch->code }} · {{ substr($session->starts_at,0,5) }} – {{ substr($session->ends_at,0,5) }} · {{ $session->room ?: $session->mode->getLabel() }}</p>
    @if (session('status'))
        <p role="status" class="mb-4 rounded-lg bg-emerald-100 p-4 text-emerald-900">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <p role="alert" class="mb-4 rounded-lg bg-red-50 p-4 text-red-900">{{ $errors->first() }}</p>
    @endif
    @if (!$started)
        <p class="mb-4 rounded-lg bg-amber-50 p-3 text-amber-950">{{ __('attendance.future') }}</p>
    @elseif ($records->isNotEmpty())
        <p class="mb-4 text-sm text-slate-700">{{ __('attendance.correction') }}</p>
    @endif
    @if ($qr)
        <details class="mb-4 rounded-xl bg-white p-4">
            <summary class="cursor-pointer font-semibold text-emerald-800">{{ __('attendance.scan') }}</summary>
            <img class="mx-auto w-full max-w-sm" src="{{ $qr }}" alt="{{ __('attendance.scan') }}">
            <p>{{ __('attendance.instructions') }}</p>
        </details>
    @endif
    <form id="register" method="post" action="{{ route('filament.teaching.save', $session) }}">
        @csrf
        <input type="hidden" name="version" value="{{ $version }}">
        @if ($started && $enrollments->isNotEmpty())
            <button type="button" hidden id="remaining" class="mb-3 min-h-11 rounded-lg border border-emerald-700 bg-white px-3 text-sm font-medium text-emerald-800">{{ __('attendance.all') }}</button>
        @endif
        @forelse ($enrollments as $enrollment)
            @php($scanned = in_array($enrollment->id, $scans, true))
            @php($suggestion = $records->get($enrollment->id)?->status?->value ?? ($scanned ? 'present' : null))
            <fieldset class="mb-3 min-w-0 rounded-xl border border-slate-200 bg-white px-2 pb-3 pt-1 sm:px-4" @disabled(!$started)>
                <legend class="max-w-full break-words px-1 text-sm font-semibold">
                    {{ $enrollment->student->fullName() }} <span class="font-normal text-slate-600">{{ $enrollment->student->student_no }}</span>
                    @if ($scanned)<span class="text-emerald-800">{{ __('attendance.scanned') }}</span>@endif
                </legend>
                <div class="mt-2 grid grid-cols-2 gap-1 min-[430px]:grid-cols-4">
                    @foreach (\App\Modules\Academics\Enums\AttendanceStatus::cases() as $status)
                        <label class="cursor-pointer">
                            <input class="peer sr-only" type="radio" name="marks[{{ $enrollment->id }}]" value="{{ $status->value }}" required
                                @checked(($errors->has('version') ? $suggestion : old('marks.'.$enrollment->id, $suggestion)) === $status->value)>
                            <span class="flex min-h-11 items-center justify-center rounded-lg border border-slate-200 text-sm font-medium peer-checked:border-emerald-800 peer-checked:bg-emerald-800 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-sky-600">{{ $status->label() }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @empty
            <p class="rounded-xl border border-slate-200 bg-white p-4">{{ __('attendance.none') }}</p>
        @endforelse
        @if ($started && $enrollments->isNotEmpty())
            <div class="sticky bottom-0 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 bg-slate-50 py-3">
                <output class="text-sm" id="progress" data-text="{{ __('attendance.progress', ['marked' => '__', 'total' => $enrollments->count()]) }}"></output>
                <button class="min-h-11 rounded-lg bg-emerald-800 px-4 text-sm font-semibold text-white">{{ __('attendance.save') }}</button>
            </div>
        @endif
    </form>
</div>
<script>
(() => {
    const form = document.getElementById('register')
    const all = document.getElementById('remaining')
    if (!all) return
    const progress = document.getElementById('progress')
    const count = () => progress.textContent = progress.dataset.text.replace('__', form.querySelectorAll('input:checked').length)
    all.hidden = false
    all.addEventListener('click', () => {
        form.querySelectorAll('fieldset').forEach(row => {
            if (!row.querySelector(':checked')) row.querySelector('[value="present"]').checked = true
        })
        count()
    })
    form.addEventListener('change', count)
    count()
})()
</script>
@endsection
