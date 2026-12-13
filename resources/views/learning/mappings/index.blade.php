@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-4xl p-6">
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-2xl font-bold">{{ __('learning.mapping.index_title') }}</h1>
        <a href="{{ route('learning.mappings.create') }}" class="btn btn-primary">{{ __('learning.mapping.new') }}</a>
    </div>

    @if (session('status'))
        <p class="mb-4 rounded bg-slate-100 p-3">{{ session('status') }}</p>
    @endif

    @if ($mappings->isEmpty())
        <p class="text-muted-foreground">{{ __('learning.mapping.empty') }}</p>
    @else
        <div class="overflow-x-auto">
            <table class="min-w-full rounded overflow-hidden">
                <thead class="bg-slate-100">
                    <tr>
                        <th class="p-3 text-start text-xs font-medium capitalize">Branch</th>
                        <th class="p-3 text-start text-xs font-medium capitalize">Moodle Course</th>
                        <th class="p-3 text-start text-xs font-medium capitalize">Fee Structure</th>
                        <th class="p-3 text-start text-xs font-medium capitalize">Sync Status</th>
                        <th class="p-3 text-start text-xs font-medium capitalize">Last Sync</th>
                        <th class="p-3 text-start text-xs font-medium capitalize">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($mappings as $mapping)
                        <tr class="border-b last:border-b-0 bg-white">
                            <td class="p-3">{{ $mapping->branch?->name }}</td>
                            <td class="p-3">
                                <span class="font-medium">{{ $mapping->moodle_course_id }}</span>
                                @if ($mapping->moodle_category_code)
                                    <br>
                                    <small class="text-muted-foreground">Category: {{ $mapping->moodle_category_code }}</small>
                                @endif
                            </td>
                            <td class="p-3">
                                <span class="font-medium">{{ $mapping->ims_fee_structure_id }}</span>
                            </td>
                            <td class="p-3">
                                @switch ($mapping->sync_status)
                                    @case('pending')
                                        <span class="inline-flex items-center rounded-full bg-yellow-100 px-2 py-0.5 text-xs font-medium text-yellow-800">
                                            {{ __('learning.mapping.sync_pending') }}
                                        </span>
                                    @case('succeeded')
                                        <span class="inline-flex items-center rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800">
                                            {{ __('learning.mapping.sync_succeeded') }}
                                        </span>
                                    @case('failed')
                                        <span class="inline-flex items-center rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800">
                                            {{ __('learning.mapping.sync_failed') }}
                                        </span>
                                    @default
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600">
                                            {{ $mapping->sync_status }}
                                        </span>
                                @endswitch
                            </td>
                            <td class="p-3">
                                @if ($mapping->last_sync_at)
                                    {{ $mapping->last_sync_at->diffForHumans() }}
                                @else
                                    —
                                @endif
                            </td>
                            <td class="p-3">
                                <div class="flex space-x-2">
                                    <a href="{{ route('learning.mappings.edit', $mapping) }}"
                                       class="underline text-primary hover:text-secondary">
                                        {{ __('learning.mapping.edit') }}
                                    </a>
                                    @if ($mapping->sync_status !== 'pending')
                                        <form method="POST"
                                              action="{{ route('learning.mappings.sync-status', $mapping) }}"
                                              onsubmit="return confirm('{{ __('learning.mapping.sync_status_update_confirm') }}')"
                                              class="inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                    class="underline text-danger hover:text-secondary text-xs"
                                                    title="{{ __('learning.mapping.sync_status_update') }}">
                                                {{ __('learning.mapping.update_status') }}
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection