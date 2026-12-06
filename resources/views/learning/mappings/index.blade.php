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
        <table class="min-w-full">
            <thead>
                <tr class="bg-slate-100">
                    <th class="p-3 text-start">{{ __('learning.mapping.branch') }}</th>
                    <th class="p-3 text-start">{{ __('learning.mapping.moodle_course') }}</th>
                    <th class="p-3 text-start">{{ __('learning.mapping.fee_structure') }}</th>
                    <th class="p-3 text-start">{{ __('learning.mapping.sync_status') }}</th>
                    <th class="p-3 text-start">{{ __('learning.mapping.last_sync') }}</th>
                    <th class="p-3 text-start">{{ __('learning.mapping.actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($mappings as $mapping)
                    <tr class="border-b last:border-b-0">
                        <td class="p-3">{{ $mapping->branch?->name }}</td>
                        <td class="p-3">{{ $mapping->moodle_course_id }}</td>
                        <td class="p-3">{{ $mapping->ims_fee_structure_id }}</td>
                        <td class="p-3">{{ $mapping->sync_status }}</td>
                        <td class="p-3">{{ $mapping->last_sync_at?->diffForHumans() ?? '—' }}</td>
                        <td class="p-3">
                            <a class="underline" href="{{ route('learning.mappings.edit', $mapping) }}">{{ __('learning.mapping.edit') }}</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
