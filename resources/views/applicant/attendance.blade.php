<section class="border-t border-slate-200 p-5 text-sm">
    @if ($next = $overview['next'])
        <h4 class="font-semibold text-slate-900">{{ __('attendance.upcoming') }}</h4>
        <p class="mt-1 mb-4 text-slate-700">{{ $next->date->format('D, d M Y') }} · {{ substr($next->starts_at, 0, 5) }} – {{ substr($next->ends_at, 0, 5) }} · {{ $next->room ?: $next->mode->getLabel() }}</p>
    @endif
    @if ($overview['history']->isEmpty())
        <p class="text-slate-600">{{ __('attendance.no_marks') }}</p>
    @else
        <details>
            <summary class="cursor-pointer py-2 font-semibold text-emerald-800">{{ __('attendance.history') }} · {{ $overview['percent'] === null ? __('attendance.unrated') : $overview['percent'].'%' }}</summary>
            <p class="my-2">{{ __('attendance.ratio', ['attended' => $overview['attended'], 'counted' => $overview['counted']]) }}</p>
            <ul class="divide-y divide-slate-200">
                @foreach ($overview['history'] as $record)
                    <li class="flex flex-wrap justify-between gap-2 py-2">
                        <span>{{ $record->session->date->format('d M Y') }} · {{ substr($record->session->starts_at, 0, 5) }}</span>
                        <strong>{{ $record->status->label() }}</strong>
                    </li>
                @endforeach
            </ul>
            <p class="mt-2 text-xs text-slate-600">{{ __('attendance.policy') }}</p>
        </details>
        @if ($overview['below'])
            <p class="mt-2 rounded-lg bg-amber-50 p-3 text-amber-950">{{ __('attendance.below', ['threshold' => $overview['threshold']]) }}</p>
        @endif
    @endif
</section>
