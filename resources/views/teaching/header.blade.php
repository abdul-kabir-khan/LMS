<div class="flex flex-wrap items-center justify-between gap-2">
    <h1 class="text-2xl font-bold tracking-tight">{{ __('attendance.sessions') }}</h1>
    @can('academics.result.enter')
        <a class="text-emerald-800 underline" href="{{ route('filament.teaching.results') }}">{{ __('assessment.title') }}</a>
    @endcan
    <form method="post" action="{{ route('filament.teaching.auth.logout') }}">
        @csrf
        <button class="min-h-11 text-sm text-emerald-800 underline">{{ __('attendance.sign_out') }}</button>
    </form>
</div>
