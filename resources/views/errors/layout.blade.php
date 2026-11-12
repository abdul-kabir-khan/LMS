<!DOCTYPE html>
<html lang="{{ \App\Support\Locale::htmlLang() }}" dir="{{ \App\Support\Locale::direction() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>@yield('title') &middot; {{ config('app.name') }}</title>

        {{--
            Deliberately self-contained: error pages must render when the app is
            unhealthy, so they never depend on the built CSS or the asset server.
            Logical properties keep the page correct in RTL locales.
        --}}
        <style>
            *, *::before, *::after { box-sizing: border-box; }
            body {
                margin: 0;
                min-height: 100vh;
                display: grid;
                place-items: center;
                padding-block: 3rem;
                padding-inline: 1.5rem;
                background: #f8fafc;
                color: #0f172a;
                font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
                line-height: 1.6;
            }
            .card {
                width: 100%;
                max-inline-size: 34rem;
                background: #fff;
                border: 1px solid #e2e8f0;
                border-radius: 1rem;
                padding-block: 2.5rem;
                padding-inline: 2.25rem;
                text-align: start;
            }
            .brand { margin: 0 0 1.5rem; font-size: 0.8125rem; font-weight: 600; letter-spacing: 0.06em; text-transform: uppercase; color: #047857; }
            .code { margin: 0 0 0.25rem; font-size: 2.75rem; font-weight: 700; letter-spacing: -0.03em; color: #047857; }
            h1 { margin: 0 0 0.75rem; font-size: 1.375rem; line-height: 1.3; }
            p { margin: 0 0 1.5rem; color: #475569; }
            .actions { display: flex; flex-wrap: wrap; gap: 0.75rem; }
            a.button {
                display: inline-block;
                padding-block: 0.625rem;
                padding-inline: 1rem;
                border-radius: 0.375rem;
                background: #047857;
                color: #fff;
                font-size: 0.875rem;
                font-weight: 500;
                text-decoration: none;
            }
            a.button:hover { background: #065f46; }
            a.quiet { color: #475569; font-size: 0.875rem; align-self: center; }
            @media (prefers-color-scheme: dark) {
                body { background: #0b1120; color: #e2e8f0; }
                .card { background: #111827; border-color: #1f2937; }
                p, a.quiet { color: #94a3b8; }
            }
        </style>
    </head>
    <body>
        <main class="card">
            <p class="brand">{{ config('app.name') }}</p>

            @yield('content')

            <div class="actions">
                <a class="button" href="{{ url('/') }}">{{ __('ui.errors.back_home') }}</a>
                <a class="quiet" href="{{ route('health') }}">{{ __('ui.errors.status_page') }}</a>
            </div>
        </main>
    </body>
</html>
