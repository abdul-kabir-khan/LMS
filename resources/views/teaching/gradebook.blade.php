@extends('layouts.app')
@section('title', $batch->code.' · '.__('assessment.title'))
@section('content')
@php
    use App\Modules\Academics\Enums\ExamStatus;
    $input = 'mt-1 block min-h-11 w-full min-w-0 rounded-lg border border-slate-300 bg-white px-3 text-base text-slate-950';
    $button = 'min-h-11 rounded-lg bg-emerald-800 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-900';
    $card = 'rounded-xl border border-slate-200 bg-white p-4 sm:p-6';
@endphp
<div class="mx-auto max-w-4xl space-y-5">
    <a href="{{ route('filament.teaching.results') }}" class="text-sm text-emerald-800 underline">← {{ __('assessment.all') }}</a>
    <div>
        <p class="text-sm font-semibold text-emerald-800">{{ $batch->code }} · {{ $batch->branch->name }}</p>
        <h1 class="mt-1 text-2xl font-bold">{{ $batch->course?->name }}</h1>
    </div>
    @if (session('status'))<p role="status" class="rounded-lg bg-emerald-100 p-4 text-emerald-950">{{ session('status') }}</p>@endif
    @if ($errors->any())<p role="alert" class="rounded-lg bg-rose-100 p-4 text-rose-950">{{ $errors->first() }}</p>@endif
    <div class="{{ $card }}">
        <div class="flex flex-wrap justify-between gap-2 font-semibold">
            <h2>{{ __('assessment.plan') }}</h2>
            <span>{{ __('assessment.remaining',['weight'=>$weight]) }}</span>
        </div>
        <progress class="mt-3 w-full accent-emerald-700" max="100" value="{{ $weight }}">{{ $weight }}%</progress>
        @can('academics.exam.manage')
            @if ($weight < 100)
                <form method="post" action="{{ route('filament.teaching.create',$batch) }}" class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                    @csrf
                    <label class="sm:col-span-2">{{ __('assessment.exam') }}<input name="title" value="{{ old('title') }}" class="{{ $input }}" maxlength="120" required></label>
                    <label>{{ __('assessment.type') }}<select name="type" class="{{ $input }}">@foreach(['written','oral','practical','project'] as $type)<option value="{{ $type }}" @selected(old('type') === $type)>{{ __('assessment.'.$type) }}</option>@endforeach</select></label>
                    <label>{{ __('assessment.date') }}<input name="exam_date" type="date" class="{{ $input }}" value="{{ old('exam_date') }}" required></label>
                    <label>{{ __('assessment.max') }}<input name="full_marks" type="number" min="1" max="10000" value="{{ old('full_marks',100) }}" class="{{ $input }}" required></label>
                    <label>{{ __('assessment.weight') }}<input name="weight_percent" type="number" min="1" max="{{ 100-$weight }}" value="{{ old('weight_percent',100-$weight) }}" class="{{ $input }}" required></label>
                    <label class="flex gap-2 sm:col-span-2"><input type="checkbox" name="partial" value="1"> {{ __('assessment.partial') }}</label>
                    <button class="{{ $button }}">{{ __('assessment.new') }}</button>
                </form>
            @endif
        @endcan
    </div>
    @if ($roster->isEmpty())<p>{{ __('assessment.no_students') }}</p>@endif
    @foreach ($exams as $exam)
        @php $entries = $exam->marks->keyBy('enrollment_id'); @endphp
        <details class="{{ $card }}" @if($exam->status===ExamStatus::Draft) open @endif>
            <summary class="cursor-pointer font-bold">
                {{ $exam->title }} · {{ $exam->weight_percent }}% · {{ __('assessment.'.$exam->status->value) }}
                <span class="mt-1 block text-sm font-normal text-slate-600">{{ $exam->exam_date->format('d M Y') }} · {{ __('assessment.'.$exam->type) }} · {{ __('assessment.max') }} {{ $exam->full_marks }}</span>
            </summary>
            <form class="mt-4" method="post" action="{{ route('filament.teaching.marks',[$batch,$exam]) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $exam->revision }}">
                <input type="hidden" name="sheet" value="{{ $exam->id }}">
                @if ($exam->status===ExamStatus::Draft)<p class="mb-2 text-sm text-slate-600">{{ __('assessment.enter',['max'=>$exam->full_marks]) }}</p>@endif
                @foreach ($roster as $entry)
                    @php
                        $mark=$entries->get($entry->id);
                        $value=$mark?->absent ? 'absent' : $mark?->score;
                    @endphp
                    <label class="flex items-center justify-between gap-3 border-t border-slate-100 py-2">
                        <span class="min-w-0 break-words font-medium">{{ $entry->student->fullName() }}<small class="block text-slate-600">{{ $entry->student->student_no }}</small></span>
                        @if ($exam->status===ExamStatus::Draft)
                            <span class="w-24 shrink-0"><input class="{{ $input }}" name="marks[{{ $entry->id }}]" value="{{ old('sheet') == $exam->id && old('revision') == $exam->revision ? old('marks.'.$entry->id,$value) : $value }}" maxlength="6" autocomplete="off"></span>
                        @else
                            <strong>{{ $mark?->absent ? __('assessment.absent') : ($value ?? '—') }}</strong>
                        @endif
                    </label>
                @endforeach
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    @if ($exam->status===ExamStatus::Draft)
                        <button name="action" value="save" class="min-h-11 rounded-lg border border-emerald-800 px-4 text-sm font-semibold text-emerald-900">{{ __('assessment.save') }}</button>
                        <button name="action" value="submit" class="{{ $button }}">{{ __('assessment.submit') }}</button>
                        @can('academics.exam.manage')
                            @if ($entries->isEmpty())<button name="action" value="remove" class="min-h-11 text-sm text-rose-800 underline">{{ __('assessment.remove') }}</button>@endif
                        @endcan
                    @elseif ($exam->status===ExamStatus::Submitted && auth()->user()->hasAnyRole(['super_admin','branch_admin']))
                        <label>{{ __('assessment.reason') }}<input class="{{ $input }}" name="reason" maxlength="255" required></label>
                        <button class="{{ $button }}" name="action" value="reopen">{{ __('assessment.reopen') }}</button>
                    @endif
                </div>
            </form>
        </details>
    @endforeach
    @can('academics.result.publish')
        @if ($weight===100 && $roster->isNotEmpty() && $exams->every(fn($exam)=>$exam->status===ExamStatus::Submitted))
            <form class="{{ $card }}" action="{{ route('filament.teaching.publish',$batch) }}" method="post">
                @csrf
                <input type="hidden" name="revision" value="{{ $revision }}">
                <h2 class="font-bold">{{ __('assessment.scale') }}</h2>
                <div class="my-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach($limits as $letter=>$limit)
                        <label>{{ $letter }}<input name="limits[{{ $letter }}]" type="number" min="1" max="100" value="{{ $limit }}" required class="{{ $input }}"></label>
                    @endforeach
                </div>
                <p class="mb-3 text-sm">{{ __('assessment.scale_help') }}</p>
                <label class="mb-4 block text-sm"><input type="checkbox" required> {{ __('assessment.confirm') }}</label>
                <button class="{{ $button }}">{{ __('assessment.publish') }}</button>
            </form>
        @endif
    @endcan
    <section class="{{ $card }}">
        <h2 class="mb-3 text-lg font-bold">{{ __('assessment.summary') }}</h2>
        @if ($results->isNotEmpty())
            <p class="rounded-lg bg-emerald-50 p-4 text-emerald-950">
                {{ __('assessment.pass') }} {{ $passed }} · {{ __('assessment.fail') }} {{ $results->count()-$passed }} · {{ __('assessment.average') }} {{ $average }}%
                <span class="mt-1 block text-sm">@foreach ($distribution as $letter=>$count) {{ $letter }} ({{ $count }}) @endforeach</span>
            </p>
        @endif
        @foreach ($roster as $entry)
            @php
                $stats=$attendance[$entry->id];
                $credential=$entry->certificate;
            @endphp
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 py-4">
                <div>
                    <h3 class="font-semibold">{{ $entry->student->fullName() }} · {{ $entry->student->student_no }}</h3>
                    <p @class(['text-sm','text-rose-800'=>$stats['below']])>{{ __('assessment.attendance') }} {{ $stats['percent']===null?'—':$stats['percent'].'%' }} · {{ $entry->result ? ($entry->result->basis_points/100).'% · '.$entry->result->grade : __('assessment.awaiting') }}</p>
                </div>
                @if ($credential)
                    <a class="text-sm text-emerald-800 underline" href="{{ route('certificate.verify',$credential->serial) }}">{{ $credential->revoked_at ? __('assessment.revoked') : __('assessment.check') }}</a>
                @endif
                @if ($credential && !$credential->revoked_at)
                    @can('academics.certificate.revoke')
                        <details class="w-full text-sm">
                            <summary class="cursor-pointer text-rose-800">{{ __('assessment.revoke') }}</summary>
                            <form method="post" action="{{ route('filament.teaching.revoke',[$batch,$credential]) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                @csrf
                                <label>{{ __('assessment.revocation') }}<input name="reason" required maxlength="255" class="{{ $input }}"></label>
                                <button class="min-h-11 rounded-lg bg-rose-800 px-4 text-white">{{ __('assessment.revoke') }}</button>
                            </form>
                        </details>
                    @endcan
                @elseif ($entry->result?->passed)
                    @can('academics.certificate.issue')
                        <form method="post" action="{{ route('filament.teaching.issue',[$batch,$entry]) }}">
                            @csrf
                            <button class="{{ $button }}">{{ $credential ? __('assessment.reissue') : __('assessment.award') }}</button>
                        </form>
                    @endcan
                @endif
            </div>
        @endforeach
    </section>
</div>
@endsection
