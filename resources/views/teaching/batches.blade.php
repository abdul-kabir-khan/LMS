@extends('layouts.app')
@section('title', __('assessment.title'))
@section('content')
<div class="mx-auto max-w-3xl">
    <a href="{{ route('filament.teaching.home') }}" class="text-sm text-emerald-800 underline">← {{ __('assessment.register') }}</a>
    <h1 class="mb-6 mt-4 text-3xl font-bold">{{ __('assessment.title') }}</h1>
    @forelse ($batches as $batch)
        <a href="{{ route('filament.teaching.book',$batch->id) }}" class="mb-3 block rounded-xl border border-slate-200 bg-white p-5 hover:border-emerald-700">
            <div class="flex flex-wrap items-center justify-between gap-2 text-sm font-semibold text-emerald-800">
                <span>{{ $batch->code }} · {{ $batch->branch->name }}</span>
                <span>{{ __('assessment.pending',['count'=>$batch->pending_count]) }}</span>
            </div>
            <h2 class="my-2 text-lg font-bold">{{ $batch->course?->name }}</h2>
            <p class="text-sm text-slate-600">{{ __('assessment.learners',['count'=>$batch->active_enrollments_count]) }} · {{ __('assessment.exams',['count'=>$batch->exams_count]) }}</p>
        </a>
    @empty
        <p>{{ __('assessment.none') }}</p>
    @endforelse
    {{ $batches->links() }}
</div>
@endsection
