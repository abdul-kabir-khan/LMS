@extends('errors.layout')

@section('title', __('ui.errors.503.title'))

@section('content')
    <p class="code">503</p>
    <h1>{{ __('ui.errors.503.title') }}</h1>
    <p>{{ __('ui.errors.503.message') }}</p>
@endsection
