@extends('layouts.app')

@section('content')
<section class="mx-auto max-w-2xl space-y-6">
    <h1 class="text-3xl font-bold">{{ __('public.about') }}</h1>
    <p class="leading-relaxed text-slate-700">{{ __('public.about_text') }}</p>
    <a class="inline-block rounded-lg bg-emerald-700 px-5 py-3 text-white" href="{{ route('catalog.index') }}">{{ __('ui.home.browse_courses') }}</a>
</section>
@endsection
