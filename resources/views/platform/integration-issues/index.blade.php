@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-6xl p-6">
    <h1 class="mb-6 text-2xl font-bold">Integration issues</h1>

    @if (session('status'))
        <p class="mb-4 rounded bg-slate-100 p-3">{{ session('status') }}</p>
    @endif

    @if ($errors->any())
        <p class="mb-4 rounded bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</p>
    @endif

    {{-- Three lists of the same rows: failed work still retrying, work waiting
         for a human, and the record of what staff gave up on. The tabs carry the
         current filters so switching keeps the branch and type a reader narrowed
         to. --}}
    @php
        $keptFilters = request()->except(['page', 'state']);
    @endphp
    <nav class="mb-4 flex gap-4 border-b text-sm">
        <a href="{{ route('integration-issues.index', $keptFilters) }}"
           class="pb-2 {{ $state === 'dead' ? 'border-b-2 border-slate-900 font-semibold' : 'text-muted-foreground' }}">
            {{ __('platform.integration_issues.dead_tab') }}
        </a>
        <a href="{{ route('integration-issues.index', $keptFilters + ['state' => 'retrying']) }}"
           class="pb-2 {{ $showingFailed ? 'border-b-2 border-slate-900 font-semibold' : 'text-muted-foreground' }}">
            {{ __('platform.integration_issues.failed_tab') }}
        </a>
        <a href="{{ route('integration-issues.index', $keptFilters + ['state' => 'dismissed']) }}"
           class="pb-2 {{ $showingDismissed ? 'border-b-2 border-slate-900 font-semibold' : 'text-muted-foreground' }}">
            {{ __('platform.integration_issues.dismissed_tab') }}
        </a>
    </nav>

    <form method="GET" action="{{ route('integration-issues.index') }}" class="mb-4 flex flex-wrap items-end gap-3">
        {{-- The filter submits back to this screen, so the list it is filtering
             has to travel with it or it would silently switch to the dead list. --}}
        @if ($state !== 'dead')
            <input type="hidden" name="state" value="{{ $state }}">
        @endif

        <label class="text-sm">
            <span class="block mb-1 text-muted-foreground">Entity type</span>
            <select name="entity_type" class="rounded border px-2 py-1 text-sm">
                <option value="">All types</option>
                @foreach ($entityTypes as $type)
                    <option value="{{ $type }}" @selected(($filters['entity_type'] ?? null) === $type)>{{ $type }}</option>
                @endforeach
            </select>
        </label>

        {{-- Always offered to an institute-level reader, and kept whenever it is
             the active filter: assigning the last unplaced row must not make the
             filter the reader is on disappear. --}}
        @if ($instituteLevel || $unassignedFilter)
            <label class="text-sm">
                <span class="block mb-1 text-muted-foreground">Branch</span>
                <select name="branch" class="rounded border px-2 py-1 text-sm">
                    <option value="">All branches</option>
                    <option value="none" @selected($unassignedFilter)>Institute-wide / no branch</option>
                    @foreach ($branches as $id => $name)
                        <option value="{{ $id }}" @selected((string) ($filters['branch'] ?? '') === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        @endif

        <label class="text-sm">
            <span class="block mb-1 text-muted-foreground">
                {{ match (true) {
                    $showingDismissed => __('platform.integration_issues.dismissed_for'),
                    $showingFailed => __('platform.integration_issues.failed_for'),
                    default => __('platform.integration_issues.dead_for'),
                } }}
            </span>
            <select name="age" class="rounded border px-2 py-1 text-sm">
                @foreach (['any' => 'Any age', '1h' => 'Over an hour', '24h' => 'Over a day', '7d' => 'Over a week'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['age'] ?? 'any') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
        <a href="{{ route('integration-issues.index', $state === 'dead' ? [] : ['state' => $state]) }}"
           class="text-sm underline">Reset</a>
    </form>

    @if ($deadJobs->isEmpty())
        <p class="text-muted-foreground">
            {{ match (true) {
                $showingDismissed => __('platform.integration_issues.empty_dismissed'),
                $showingFailed => __('platform.integration_issues.empty_failed'),
                default => __('platform.integration_issues.empty_dead'),
            } }}
        </p>
    @elseif ($showingFailed)
        <p class="mb-2 text-sm text-muted-foreground">
            {{ __('platform.integration_issues.failed_count', ['count' => $deadJobs->total()]) }}
        </p>

        {{-- Read-only apart from the nudge: a failed row is not given up on and
             its attempt is already counted, so the one useful action is to stop
             it waiting out its backoff step. --}}
        <table class="min-w-full">
            <thead>
                <tr class="bg-slate-100">
                    <th class="p-3 text-start">Entity</th>
                    <th class="p-3 text-start">Branch</th>
                    <th class="p-3 text-start">Action</th>
                    <th class="p-3 text-start">Attempts</th>
                    <th class="p-3 text-start">Failed at</th>
                    <th class="p-3 text-start">Why it failed</th>
                    <th class="p-3 text-start">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($deadJobs as $job)
                    <tr class="border-b last:border-b-0 align-top">
                        <td class="p-3">
                            {{ $job->entity_type }}
                            <span class="block text-xs text-muted-foreground">#{{ $job->entity_id }}</span>
                        </td>
                        <td class="p-3">{{ $job->branch?->name ?? 'Institute-wide' }}</td>
                        <td class="p-3">{{ $job->action }}</td>
                        <td class="p-3">{{ $job->retry_count }}</td>
                        <td class="p-3">{{ $job->failed_at?->diffForHumans() ?? '—' }}</td>
                        <td class="p-3 max-w-xs break-words text-sm">
                            {{ $job->last_error ?? 'No reason was recorded.' }}
                        </td>
                        <td class="p-3">
                            <form method="POST" action="{{ route('integration-issues.retry', ['job' => $job->id]) }}">
                                @csrf
                                <button type="submit" class="btn btn-primary btn-sm">
                                    {{ __('platform.integration_issues.retry_now') }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="mt-4">
            {{ $deadJobs->links() }}
        </div>
    @elseif ($showingDismissed)
        <p class="mb-2 text-sm text-muted-foreground">
            {{ __('platform.integration_issues.dismissed_count', ['count' => $deadJobs->total()]) }}
        </p>

        {{-- Read-only on purpose: a dismissed row is finished work. Nothing here
             retries, dismisses or re-places it, so the reason and the actor are
             the whole value of the list. --}}
        <table class="min-w-full">
            <thead>
                <tr class="bg-slate-100">
                    <th class="p-3 text-start">Entity</th>
                    <th class="p-3 text-start">Branch</th>
                    <th class="p-3 text-start">Action</th>
                    <th class="p-3 text-start">Attempts</th>
                    <th class="p-3 text-start">Dismissed</th>
                    <th class="p-3 text-start">Dismissed by</th>
                    <th class="p-3 text-start">Reason</th>
                    <th class="p-3 text-start">Why it failed</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($deadJobs as $job)
                    <tr class="border-b last:border-b-0 align-top">
                        <td class="p-3">
                            {{ $job->entity_type }}
                            <span class="block text-xs text-muted-foreground">#{{ $job->entity_id }}</span>
                        </td>
                        <td class="p-3">{{ $job->branch?->name ?? 'Institute-wide' }}</td>
                        <td class="p-3">{{ $job->action }}</td>
                        <td class="p-3">{{ $job->retry_count }}</td>
                        <td class="p-3">{{ $job->dismissed_at?->diffForHumans() ?? '—' }}</td>
                        <td class="p-3">{{ $job->dismissedBy?->name ?? '—' }}</td>
                        <td class="p-3 max-w-xs break-words text-sm">{{ $job->dismiss_reason ?? '—' }}</td>
                        <td class="p-3 max-w-xs break-words text-sm">
                            {{ $job->last_error ?? 'No reason was recorded.' }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p class="mt-4 text-xs text-muted-foreground">
            {{ __('platform.integration_issues.retention', ['days' => $retentionDays]) }}
        </p>

        <div class="mt-4">
            {{ $deadJobs->links() }}
        </div>
    @else
        <p class="mb-2 text-sm text-muted-foreground">
            {{ $deadJobs->total() }} dead job(s) need attention.
        </p>

        <form method="POST" id="outbox-bulk-form">
            @csrf

            <div class="mb-3 flex flex-wrap items-end gap-3">
                <button type="submit" formaction="{{ route('integration-issues.bulk-retry') }}"
                        class="btn btn-primary btn-sm">Retry selected</button>

                <input name="reason" type="text" maxlength="500" placeholder="Dismissal reason"
                       class="rounded border px-2 py-1 text-sm">
                <button type="submit" formaction="{{ route('integration-issues.bulk-dismiss') }}"
                        class="btn btn-secondary btn-sm">Dismiss selected</button>
            </div>

            <table class="min-w-full">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="p-3 text-start">
                            <input type="checkbox" onclick="document.querySelectorAll('input[name=&quot;jobs[]&quot;]').forEach((box) => { box.checked = this.checked; })">
                        </th>
                        <th class="p-3 text-start">Entity</th>
                        <th class="p-3 text-start">Branch</th>
                        <th class="p-3 text-start">Action</th>
                        <th class="p-3 text-start">Attempts</th>
                        <th class="p-3 text-start">Failed at</th>
                        <th class="p-3 text-start">Why it failed</th>
                        <th class="p-3 text-start">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($deadJobs as $job)
                        <tr class="border-b last:border-b-0 align-top">
                            <td class="p-3">
                                <input type="checkbox" name="jobs[]" value="{{ $job->id }}">
                            </td>
                            <td class="p-3">
                                {{ $job->entity_type }}
                                <span class="block text-xs text-muted-foreground">#{{ $job->entity_id }}</span>
                            </td>
                            <td class="p-3">
                                {{ $job->branch?->name ?? 'Institute-wide' }}

                                @if ($instituteLevel && $job->branch_id === null)
                                    <div class="mt-2 flex items-center gap-2">
                                        <select name="branch_id" form="assign-{{ $job->id }}" required
                                                class="rounded border px-2 py-1 text-sm">
                                            <option value="">Assign to…</option>
                                            @foreach ($assignableBranches as $id => $name)
                                                <option value="{{ $id }}">{{ $name }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" form="assign-{{ $job->id }}"
                                                class="btn btn-secondary btn-sm">Assign</button>
                                    </div>
                                @endif
                            </td>
                            <td class="p-3">{{ $job->action }}</td>
                            <td class="p-3">{{ $job->retry_count }}</td>
                            <td class="p-3">{{ $job->dead_at?->diffForHumans() ?? '—' }}</td>
                            <td class="p-3 max-w-xs break-words text-sm">
                                {{ $job->last_error ?? 'No reason was recorded.' }}
                            </td>
                            <td class="p-3">
                                <button type="submit" formaction="{{ route('integration-issues.retry', ['job' => $job->id]) }}"
                                        class="btn btn-primary btn-sm">Retry</button>

                                <button type="submit" formaction="{{ route('integration-issues.dismiss', ['job' => $job->id]) }}"
                                        class="btn btn-secondary btn-sm mt-2">Dismiss</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </form>

        {{-- A form cannot be nested, so each row's assign form lives here and the
             select and button in the table point at it with the `form` attribute. --}}
        @foreach ($deadJobs as $job)
            @if ($instituteLevel && $job->branch_id === null)
                <form id="assign-{{ $job->id }}" method="POST"
                      action="{{ route('integration-issues.assign-branch', ['job' => $job->id]) }}">
                    @csrf
                </form>
            @endif
        @endforeach

        <div class="mt-4">
            {{ $deadJobs->links() }}
        </div>
    @endif
</div>
@endsection
