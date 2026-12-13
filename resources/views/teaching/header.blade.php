<div class="flex flex-wrap items-center justify-between gap-2">
    <h1 class="text-2xl font-bold tracking-tight">{{ __('attendance.sessions') }}</h1>
    <form method="post" action="{{ route('filament.teaching.auth.logout') }}">
        @csrf
        <button class="min-h-11 text-sm text-emerald-800 underline">{{ __('attendance.sign_out') }}</button>
    </form>
</div>
