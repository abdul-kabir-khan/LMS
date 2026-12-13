@extends('layouts.app')

@section('content')
<section class="mx-auto max-w-2xl space-y-6">
    <h1 class="text-3xl font-bold">{{ __('public.faq') }}</h1>
    @foreach(__('public.questions') as [$question, $answer])
        <details class="rounded-xl border border-slate-200 bg-white p-5">
            <summary class="cursor-pointer font-semibold">{{ $question }}</summary>
            <p class="mt-3 leading-relaxed text-slate-700">{{ $answer }}</p>
        </details>
    @endforeach
    <a class="inline-block text-emerald-800 underline" href="{{ route('contact.create') }}">{{ __('public.contact.title') }}</a>
</section>
@endsection
