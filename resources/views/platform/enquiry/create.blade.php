@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-xl">
    <h1 class="text-3xl font-bold">{{ __('public.contact.title') }}</h1>
    @if(session('status'))
        <p class="mt-6 rounded-lg bg-emerald-100 p-4 text-emerald-900" role="status">{{ session('status') }}</p>
    @endif
    <form method="POST" action="{{ route('contact.store') }}" class="mt-6 space-y-5">
        @csrf
        @foreach(['name' => 'text', 'email' => 'email', 'phone' => 'tel', 'subject' => 'text', 'message' => 'textarea'] as $field => $type)
            <div>
                <label class="block font-medium" for="{{ $field }}">{{ __('public.contact.'.$field) }}</label>
                @if($type === 'textarea')
                    <textarea name="message" id="message" rows="5" maxlength="5000" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-3">{{ old('message') }}</textarea>
                @else
                    <input type="{{ $type }}" name="{{ $field }}" id="{{ $field }}" @required($field !== 'phone')
                        maxlength="{{ $field === 'phone' ? 50 : 255 }}" value="{{ old($field) }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-3">
                @endif
                @error($field) <p role="alert" class="text-red-700">{{ $message }}</p> @enderror
            </div>
        @endforeach
        <button type="submit" class="rounded-lg bg-emerald-700 px-5 py-3 font-medium text-white hover:bg-emerald-800">{{ __('public.contact.submit') }}</button>
    </form>
</div>
@endsection
