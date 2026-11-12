@extends('errors.layout')

@section('title', __('ui.errors.403.title'))

@section('content')
    <p class="code">403</p>
    <h1>{{ __('ui.errors.403.title') }}</h1>
    <p>{{ __('ui.errors.403.message') }}</p>
@endsection
