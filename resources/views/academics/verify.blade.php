<!DOCTYPE html>
<html lang="en"><head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('assessment.check') }}</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite('resources/css/app.css')
    @endif
</head>
<body class="bg-slate-50 p-6 text-slate-900">
    <main class="mx-auto mt-12 max-w-lg rounded-xl border border-slate-200 bg-white p-8">
        <p class="text-sm text-slate-600">{{ config('app.name') }}</p>
        <h1 @class(['my-4 text-2xl font-bold', $item && !$item->revoked_at ? 'text-emerald-800' : 'text-red-800'])>
            {{ __('assessment.'.(!$item ? 'unknown' : ($item->revoked_at ? 'revoked' : 'valid'))) }}
        </h1>
        @if ($item)
            <p class="font-semibold">{{ $item->student_name }}</p>
            <p>{{ $item->course_name }}</p>
            <p class="mt-4 text-sm text-slate-600">{{ __('assessment.issued_on') }} {{ $item->issued_at->format('d M Y') }}</p>
        @endif
    </main>
</body></html>
