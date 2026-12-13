@extends('layouts.app')

@section('content')
<div class="max-w-6xl mx-auto p-6">
    <h1 class="text-3xl font-bold mb-6">Audit Log</h1>

    <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
                <label class="block text-sm font-medium mb-2">Actor (user ID)</label>
                <input type="text" name="actor_id" value="{{ request('actor_id') }}" class="mt-1 block w-full rounded border px-3 py-2">
            </div>
            <div>
                <label class="block text-sm font-medium mb-2">Entity Type</label>
                <select name="entity_type" class="mt-1 block w-full rounded border px-3 py-2">
                    <option value="">-- All Types --</option>
                    @foreach ([
                        'App\Modules\Finance\Models\Discount' => 'Discount',
                        'App\Modules\Students\Models\Student' => 'Student',
                        'App\Modules\Instructors\Models\Instructor' => 'Instructor',
                        'App\Modules\Academics\Models\Certificate' => 'Certificate',
                    ] as $entityType => $label)
                        <option value="{{ $entityType }}" @selected(request('entity_type') === $entityType)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium mb-2">Date From</label>
                <input type="date" name="date_from" value="{{ request('date_from') }}" class="mt-1 block w-full rounded border px-3 py-2">
            </div>
            <div>
                <label class="block text-sm font-medium mb-2">Date To</label>
                <input type="date" name="date_to" value="{{ request('date_to') }}" class="mt-1 block w-full rounded border px-3 py-2">
            </div>
            <label class="block text-sm font-medium">
                {{ __('ui.nav.action') }}
                <input type="text" name="action" value="{{ request('action') }}" class="mt-2 block w-full rounded border px-3 py-2">
            </label>
            <div class="self-end">
                <button type="submit" class="w-full rounded bg-emerald-700 px-4 py-2 font-medium text-white">Search</button>
            </div>
        </form>
    </div>

    @if($auditLogs->isNotEmpty())
    <div class="overflow-x-auto">
        <table class="min-w-full">
            <thead>
                <tr class="bg-slate-100">
                    <th class="p-3 text-left">Date</th>
                    <th class="p-3 text-left">Actor</th>
                    <th class="p-3 text-left">Action</th>
                    <th class="p-3 text-left">Entity</th>
                    <th class="p-3 text-left">IP</th>
                </tr>
            </thead>
            <tbody>
                @foreach($auditLogs as $log)
                <tr class="border-b last:border-b-0">
                    <td class="p-3">{{ $log->created_at->format('Y-m-d H:i') }}</td>
                    <td class="p-3">{{ $log->actor?->name ?? $log->actor_id }}</td>
                    <td class="p-3">{{ $log->action }}</td>
                    <td class="p-3">
                        {{ str_replace('App\\', '', $log->entity_type) }}
                        @if($log->entity_id)
                            (ID: {{ $log->entity_id }})
                        @endif
                    </td>
                    <td class="p-3">{{ $log->actor_ip ?? '-' }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $auditLogs->links() }}
    @else
    <div class="py-12 text-center text-slate-500">
        <p>No audit logs found matching your criteria.</p>
    </div>
    @endif
</div>
@endsection
