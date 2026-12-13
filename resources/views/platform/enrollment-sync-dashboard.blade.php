@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-7xl p-6">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('learning.enrollment_sync_dashboard_title') }}</h1>
        <p class="text-muted-foreground mt-2">
            {{ __('learning.enrollment_sync_dashboard_subtitle') }}
        </p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Pending Sync Cards -->
        <div class="rounded-lg border overflow-hidden">
            <div class="bg-blue-500 text-white p-4">
                <div class="flex items-center">
                    <div class="w-8 h-8 rounded-full bg-white p-2 flex items-center justify-center">
                        <svg class="w-5 h-5 text-blue-800" fill="none" stroke="currentColor">
                            <path d="M12 6v6l4 2" />
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-medium">Pending Sync</p>
                        <p class="text-3xl font-bold" id="pending-count">Loading...</p>
                    </div>
                </div>
            </div>
            <div class="p-4">
                <p class="text-sm text-muted-foreground">
                    Enrolments waiting to be synced to Moodle
                </p>
            </div>
        </div>

        <!-- Successful Sync Cards -->
        <div class="rounded-lg border overflow-hidden">
            <div class="bg-green-500 text-white p-4">
                <div class="flex items-center">
                    <div class="w-8 h-8 rounded-full bg-white p-2 flex items-center justify-center">
                        <svg class="w-5 h-5 text-green-800" fill="none" stroke="currentColor">
                            <path d="M12 6v6l4 2" />
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-medium">Succeeded</p>
                        <p class="text-3xl font-bold" id="succeeded-count">Loading...</p>
                    </div>
                </div>
            </div>
            <div class="p-4">
                <p class="text-sm text-muted-foreground">
                    Enrolments successfully synced to Moodle
                </p>
            </div>
        </div>

        <!-- Failed Sync Cards -->
        <div class="rounded-lg border overflow-hidden">
            <div class="bg-red-500 text-white p-4">
                <div class="flex items-center">
                    <div class="w-8 h-8 rounded-full bg-white p-2 flex items-center justify-center">
                        <svg class="w-5 h-5 text-red-800" fill="none" stroke="currentColor">
                            <path d="M12 6v6l4 2" />
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-medium">Failed</p>
                        <p class="text-3xl font-bold" id="failed-count">Loading...</p>
                    </div>
                </div>
            </div>
            <div class="p-4">
                <p class="text-sm text-muted-foreground">
                    Enrolments with sync errors
                </p>
            </div>
        </div>

        <!-- Retry Section -->
        <div class="rounded-lg border p-6">
            <h2 class="font-medium mb-4">{{ __('learning.enrollment_sync_retry_section') }}</h2>
            <div class="space-y-3">
                <p class="text-sm text-muted-foreground">
                    {{ __('learning.enrollment_sync_retry_help') }}
                </p>
                <button id="retry-all-btn"
                        class="btn btn-primary w-full"
                        disabled>
                    {{ __('learning.enrollment_sync_retry_all') }}
                </button>
            </div>
        </div>
    </div>

    <!-- Failed Enrolments Table -->
    <div class="mt-6 rounded-lg border p-6">
        <h2 class="font-medium mb-4">{{ __('learning.enrollment_sync_failures_title') }}</h2>
        
        @can('learning.sync.retry')
        <div class="mb-4 flex items-center justify-between">
            <select id="filter-age" class="rounded border px-3 py-2 text-sm">
                <option value="any">{{ __('learning.enrollment_sync_all_time') }}</option>
                <option value="1h">{{ __('learning.enrollment_sync_1h') }}</option>
                <option value="24h">{{ __('learning.enrollment_sync_24h') }}</option>
                <option value="7d">{{ __('learning.enrollment_sync_7d') }}</option>
            </select>
            
            <button id="retry-selected-btn"
                    class="btn btn-primary"
                    disabled>
                {{ __('learning.enrollment_sync_retry_selected') }}
            </button>
        </div>
        @endcan
        
        @if ($failedEnrolments->isEmpty())
            <p class="text-muted-foreground">{{ __('learning.enrollment_sync_no_failures') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full rounded overflow-hidden">
                    <thead class="bg-slate-100">
                        <tr>
                            <th class="p-3 text-start text-xs font-medium capitalize">{{ __('learning.mapping.branch') }}</th>
                            <th class="p-3 text-start text-xs font-medium capitalize">{{ __('learning.mapping.moodle_course') }}</th>
                            <th class="p-3 text-start text-xs font-medium capitalize">{{ __('learning.mapping.fee_structure') }}</th>
                            <th class="p-3 text-start text-xs font-medium capitalize">{{ __('learning.sync_status') }}</th>
                            <th class="p-3 text-start text-xs font-medium capitalize">{{ __('learning.mapping.last_sync') }}</th>
                            <th class="p-3 text-start text-xs font-medium capitalize">{{ __('learning.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($failedEnrolments as $enrolment)
                            <tr class="border-b last:border-b-0 bg-white">
                                <td class="p-3">{{ $enrolment->branch?->name }}</td>
                                <td class="p-3">
                                    <span class="font-medium">{{ $enrolment->student->id }}</span>
                                    <br>
                                    <small class="text-muted-foreground">
                                        {{ $enrolment->student->name }}
                                    </small>
                                </td>
                                <td class="p-3">
                                    <span class="font-medium">{{ $enrolment->fee_structure_id }}</span>
                                </td>
                                <td class="p-3">
                                    <span class="inline-flex items-center rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800">
                                        Failed
                                    </span>
                                </td>
                                <td class="p-3">
                                    @if ($enrolment->dead_at)
                                        {{ Carbon\Carbon::parse($enrolment->dead_at)->diffForHumans() }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="p-3">
                                    @can('learning.sync.retry')
                                        <form method="POST"
                                              action="{{ route('integration-issues.retry', $enrolment->id) }}"
                                              onsubmit="return confirm('{{ __('learning.enrollment_sync_retry_confirm') }}')"
                                              class="inline">
                                            @csrf
                                            @method('PUT')
                                            <button type="submit"
                                                    class="underline text-primary hover:text-secondary text-xs"
                                                    title="{{ __('learning.enrollment_sync_retry') }}">
                                                {{ __('learning.enrollment_sync_retry') }}
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="text-muted-foreground">{{ __('learning.enrollment_sync_no_failures') }}</p>
        @endif
    </div>
</div>
@endsection