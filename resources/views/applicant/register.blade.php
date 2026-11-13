@extends('layouts.app')

@section('title', __('ui.applicant.title').' · '.config('app.name'))

@php
    $field = 'mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-emerald-700 focus:outline focus:outline-2 focus:outline-offset-0 focus:outline-emerald-700';
    $label = 'block text-sm font-medium text-slate-800';
    $error = 'mt-1 text-sm text-red-700';
@endphp

@section('content')
    <div class="max-w-2xl">
        <p class="text-sm font-medium uppercase tracking-wide text-emerald-700">{{ __('ui.applicant.eyebrow') }}</p>
        <h1 class="mt-3 text-3xl font-bold tracking-tight text-slate-900">{{ __('ui.applicant.heading') }}</h1>
        <p class="mt-3 text-base leading-relaxed text-slate-600">{{ __('ui.applicant.intro') }}</p>

        <form method="POST" action="{{ route('applicant.register.store') }}" class="mt-8 rounded-xl border border-slate-200 bg-white p-6">
            @csrf

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="first_name" class="{{ $label }}">{{ __('ui.applicant.first_name') }}</label>
                    <input id="first_name" name="first_name" type="text" value="{{ old('first_name') }}" autocomplete="given-name" required
                           @class([$field, 'border-red-500' => $errors->has('first_name')])>
                    @error('first_name') <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="last_name" class="{{ $label }}">{{ __('ui.applicant.last_name') }}</label>
                    <input id="last_name" name="last_name" type="text" value="{{ old('last_name') }}" autocomplete="family-name" required
                           @class([$field, 'border-red-500' => $errors->has('last_name')])>
                    @error('last_name') <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="email" class="{{ $label }}">{{ __('ui.applicant.email') }}</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required
                           @class([$field, 'border-red-500' => $errors->has('email')])>
                    @error('email') <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="phone" class="{{ $label }}">{{ __('ui.applicant.phone') }}</label>
                    <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" autocomplete="tel" required
                           @class([$field, 'border-red-500' => $errors->has('phone')])>
                    @error('phone') <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="dob" class="{{ $label }}">{{ __('ui.applicant.dob') }}</label>
                    <input id="dob" name="dob" type="date" value="{{ old('dob') }}" autocomplete="bday"
                           @class([$field, 'border-red-500' => $errors->has('dob')])>
                    @error('dob') <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="gender" class="{{ $label }}">{{ __('ui.applicant.gender') }}</label>
                    <select id="gender" name="gender" @class([$field, 'border-red-500' => $errors->has('gender')])>
                        <option value="">{{ __('ui.applicant.prefer_not_to_say') }}</option>
                        @foreach (['male', 'female', 'other'] as $gender)
                            <option value="{{ $gender }}" @selected(old('gender') === $gender)>{{ __('ui.applicant.gender_'.$gender) }}</option>
                        @endforeach
                    </select>
                    @error('gender') <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="cnic" class="{{ $label }}">{{ __('ui.applicant.cnic') }}</label>
                    <input id="cnic" name="cnic" type="text" value="{{ old('cnic') }}"
                           @class([$field, 'border-red-500' => $errors->has('cnic')])>
                    @error('cnic') <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="city" class="{{ $label }}">{{ __('ui.applicant.city') }}</label>
                    <input id="city" name="city" type="text" value="{{ old('city') }}" autocomplete="address-level2"
                           @class([$field, 'border-red-500' => $errors->has('city')])>
                    @error('city') <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="password" class="{{ $label }}">{{ __('ui.applicant.password') }}</label>
                    <input id="password" name="password" type="password" autocomplete="new-password" required
                           @class([$field, 'border-red-500' => $errors->has('password')])>
                    <p class="mt-1 text-xs text-slate-500">{{ __('ui.applicant.password_hint') }}</p>
                    @error('password') <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="{{ $label }}">{{ __('ui.applicant.password_confirmation') }}</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required
                           class="{{ $field }}">
                </div>
            </div>

            <div class="mt-6 flex items-start gap-3">
                <input id="terms" name="terms" type="checkbox" value="1" @checked(old('terms')) required
                       class="mt-1 h-4 w-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-700">
                <label for="terms" class="text-sm text-slate-700">{{ __('ui.applicant.terms') }}</label>
            </div>
            @error('terms') <p class="{{ $error }}">{{ $message }}</p> @enderror

            <button type="submit" class="mt-6 w-full rounded-md bg-emerald-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                {{ __('ui.applicant.submit') }}
            </button>
        </form>

        <p class="mt-4 text-sm text-slate-600">
            {{ __('ui.applicant.have_account') }}
            <a href="{{ route('login') }}" class="font-medium text-emerald-700 hover:text-emerald-800">{{ __('ui.applicant.sign_in') }}</a>
        </p>
    </div>
@endsection
