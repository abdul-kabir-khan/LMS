@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-2xl p-6">
    <h1 class="mb-6 text-2xl font-bold">{{ __('learning.mapping.edit_title', ['course' => $mapping->moodle_course_id]) }}</h1>

    @if (session('status'))
        <p class="mb-4 rounded bg-slate-100 p-3">{{ session('status') }}</p>
    @endif

    <dl class="mb-6 grid grid-cols-2 gap-3">
        <dt class="font-medium">{{ __('learning.mapping.branch') }}</dt>
        <dd>{{ $mapping->branch?->name }}</dd>
        <dt class="font-medium">{{ __('learning.mapping.fee_structure') }}</dt>
        <dd>{{ $mapping->ims_fee_structure_id }}</dd>
        <dt class="font-medium">{{ __('learning.mapping.sync_status') }}</dt>
        <dd>{{ $mapping->sync_status }}</dd>
        <dt class="font-medium">{{ __('learning.mapping.last_sync') }}</dt>
        <dd>{{ $mapping->last_sync_at?->diffForHumans() ?? '—' }}</dd>
    </dl>

    <form method="POST" action="{{ route('learning.mappings.sync-status', $mapping) }}" class="space-y-4">
        @csrf
        @method('PATCH')

        <div>
            <label class="block text-sm font-medium" for="sync_status">{{ __('learning.mapping.sync_status') }}</label>
            <select id="sync_status" name="sync_status" class="mt-1 block w-full rounded border px-3 py-2">
                @foreach (['pending', 'succeeded', 'failed'] as $status)
                    <option value="{{ $status }}" @selected($mapping->sync_status === $status)>{{ $status }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium" for="reason">{{ __('learning.mapping.reason') }}</label>
            <input id="reason" name="reason" type="text" class="mt-1 block w-full rounded border px-3 py-2">
        </div>

        <button type="submit" class="btn btn-primary">{{ __('learning.mapping.update_status') }}</button>
    </form>
</div>
@endsection
