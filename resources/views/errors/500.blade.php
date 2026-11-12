@extends('errors.layout')

@section('title', __('ui.errors.500.title'))

@section('content')
    <p class="code">500</p>
    <h1>{{ __('ui.errors.500.title') }}</h1>
    <p>{{ __('ui.errors.500.message') }}</p>
@endsection
