<!DOCTYPE html>
<html lang="{{ \App\Support\Locale::htmlLang() }}" dir="{{ \App\Support\Locale::direction() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="light">
        <meta name="theme-color" content="#065f46">
        <link rel="manifest" href="/lms.webmanifest">
        <link rel="apple-touch-icon" href="/lms-192.png">
        <script src="/lms-install.js" defer></script>

        <title>@yield('title', config('app.name'))</title>

        {{-- Assets are optional in development and required in production (CI builds them). --}}
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css'])
        @endif
    </head>
    <body class="flex min-h-screen flex-col bg-slate-50 text-slate-900 antialiased">
        <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:top-3 focus:start-3 focus:rounded-md focus:bg-emerald-700 focus:px-4 focus:py-2 focus:text-white">
            {{ __('ui.nav.skip') }}
        </a>

        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-4 px-6 py-4">
                <a href="{{ route('home') }}" class="text-base font-semibold tracking-tight text-slate-900">
                    {{ config('app.name') }}
                </a>

                <nav class="flex flex-wrap items-center gap-2 text-sm" aria-label="{{ __('ui.nav.primary') }}">
                    <a href="{{ route('catalog.index') }}" class="rounded-md px-3 py-2 text-slate-600 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                        {{ __('ui.nav.catalog') }}
                    </a>
                    <a href="{{ route('contact.create') }}" class="rounded-md px-3 py-2 text-slate-700 hover:bg-slate-100">{{ __('public.contact.title') }}</a>
                    @guest
                    <a href="{{ route('applicant.register') }}" class="rounded-md px-3 py-2 text-slate-600 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                        {{ __('ui.nav.apply') }}
                    </a>
                    <a href="{{ route('login') }}" class="rounded-md px-3 py-2 text-slate-700 hover:bg-slate-100">{{ __('ui.applicant.sign_in') }}</a>
                    @else
                        @if(auth()->user()->hasRole('applicant'))
                            <a href="{{ route('applicant.status') }}" class="rounded-md px-3 py-2 text-emerald-800">{{ __('public.status') }}</a>
                        @endif
                    @endguest
                    {{-- The queue of failed Moodle syncs, for the roles that may
                         act on them; nobody else sees a link to a 403. --}}
                    @can('learning.sync.retry')
                        <a href="{{ route('integration-issues.index') }}" class="rounded-md px-3 py-2 text-slate-600 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                            {{ __('ui.nav.integration_issues') }}
                        </a>
                    @endcan

                    @guest
                        <a href="{{ route('filament.teaching.auth.login') }}" class="rounded-md px-3 py-2 text-slate-700 hover:bg-slate-100">{{ __('attendance.teaching') }}</a>
                    @else
                        @can('academics.attendance.mark')
                            <a href="{{ route('filament.teaching.home') }}" class="rounded-md px-3 py-2 text-emerald-800">{{ __('attendance.title') }}</a>
                        @endcan
                    @endguest
                    @if (!auth()->check() || auth()->user()->hasAnyRole(\App\Modules\Platform\Models\User::STAFF_ROLES))
                    <a href="{{ url('/admin') }}" class="rounded-md bg-emerald-700 px-3 py-2 font-medium text-white hover:bg-emerald-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                        {{ __('ui.nav.portal') }}
                    </a>
                    @endif
                </nav>
            </div>
        </header>

        <main id="main" class="mx-auto w-full max-w-6xl flex-1 px-6 py-12">
            @yield('content')
        </main>

        <footer class="border-t border-slate-200 bg-white">
            <div class="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-2 px-6 py-6 text-sm text-slate-500">
                <p>&copy; {{ date('Y') }} {{ config('app.name') }}</p>
                <a class="hover:underline" href="{{ route('about') }}">{{ __('public.about') }}</a>
                <a class="hover:underline" href="{{ route('faq') }}">{{ __('public.faq') }}</a>
            </div>
        </footer>
    </body>
</html>
