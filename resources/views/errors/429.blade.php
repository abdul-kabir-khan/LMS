@extends('errors.layout')

@section('title', __('ui.errors.429.title'))

@section('content')
    <p class="code">429</p>
    <h1>{{ __('ui.errors.429.title') }}</h1>
    <p>{{ __('ui.errors.429.message') }}</p>
@endsection
