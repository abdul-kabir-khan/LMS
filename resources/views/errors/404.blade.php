@extends('errors.layout')

@section('title', __('ui.errors.404.title'))

@section('content')
    <p class="code">404</p>
    <h1>{{ __('ui.errors.404.title') }}</h1>
    <p>{{ __('ui.errors.404.message') }}</p>
@endsection
