@extends('layouts.app')

@section('title', __('ui.applicant.login_heading').' · '.config('app.name'))

@section('content')
    <div class="max-w-md">
        <h1 class="text-3xl font-bold tracking-tight text-slate-900">{{ __('ui.applicant.login_heading') }}</h1>
        <p class="mt-3 text-base text-slate-600">{{ __('ui.applicant.login_intro') }}</p>

        <form method="POST" action="{{ route('applicant.login.store') }}" class="mt-8 space-y-5 rounded-xl border border-slate-200 bg-white p-6">
            @csrf

            <div>
                <label for="email" class="block text-sm font-medium text-slate-800">{{ __('ui.applicant.email') }}</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus
                       class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-emerald-700 focus:outline focus:outline-2 focus:outline-offset-0 focus:outline-emerald-700">
                @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password" class="block text-sm font-medium text-slate-800">{{ __('ui.applicant.password') }}</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required
                       class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-emerald-700 focus:outline focus:outline-2 focus:outline-offset-0 focus:outline-emerald-700">
                @error('password') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-700">
                {{ __('ui.applicant.remember') }}
            </label>

            <button type="submit" class="w-full rounded-md bg-emerald-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                {{ __('ui.applicant.sign_in') }}
            </button>
        </form>

        <p class="mt-4 text-sm text-slate-600">
            {{ __('ui.applicant.no_account') }}
            <a href="{{ route('applicant.register') }}" class="font-medium text-emerald-700 hover:text-emerald-800">{{ __('ui.applicant.create_account') }}</a>
        </p>
    </div>
@endsection
