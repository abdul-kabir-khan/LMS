@extends('layouts.app')
@section('title', __('reports.title'))
@section('content')
<div class="space-y-6">
    <a href="{{ route('filament.admin.pages.dashboard') }}" class="text-sm text-emerald-800 underline">{{ __('reports.admin') }}</a>
    <h1 class="text-3xl font-bold">{{ __('reports.title') }}</h1>
    @if ($errors->any())<p class="text-red-800" role="alert">{{ $errors->first() }}</p>@endif
    <form class="grid gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-3" action="{{ route('filament.admin.reports') }}" method="get">
        @php($field = 'mt-1 block min-h-11 w-full min-w-0 rounded-lg border border-slate-300 bg-white px-3')
        <label class="min-w-0">{{ __('reports.type') }}
            <select name="type" class="{{ $field }}" onchange="this.form.requestSubmit()">
                @foreach ($types as $option)
                    <option value="{{ $option }}" @selected($type===$option)>{{ __('reports.'.$option) }}</option>
                @endforeach
            </select>
        </label>
        <label class="min-w-0">{{ __('reports.branch') }}
            <select name="branch" class="{{ $field }}" onchange="this.form.course.value='';this.form.batch.value='';this.form.requestSubmit()">
                @foreach ($branches as $item)
                    <option value="{{ $item->id }}" @selected($branch->id===$item->id)>{{ $item->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="min-w-0">{{ __('reports.course') }}
            <select name="course" class="{{ $field }}" onchange="this.form.batch.value=''">
                <option value="">{{ __('reports.all') }}</option>
                @foreach ($courses as $item)
                    <option value="{{ $item->id }}" @selected($course===$item->id)>{{ $item->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="min-w-0">{{ __('reports.batch') }}
            <select name="batch" class="{{ $field }}">
                <option value="">{{ __('reports.all') }}</option>
                @foreach ($batches as $item)
                    <option value="{{ $item->id }}" @selected($batch===$item->id)>{{ $item->code }}</option>
                @endforeach
            </select>
        </label>
        @if ($type !== 'aging')
        <label class="min-w-0">{{ __('reports.from') }}<input class="{{ $field }}" required type="date" name="from" value="{{ $from }}"></label>
        <label class="min-w-0">{{ __('reports.to') }}<input class="{{ $field }}" required type="date" name="to" value="{{ $to }}"></label>
        @endif
        <button class="min-h-11 rounded-lg bg-emerald-800 px-5 font-semibold text-white">{{ __('reports.show') }}</button>
    </form>
    <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
        <div class="flex flex-wrap justify-between gap-3">
            <div>
                <h2 class="text-xl font-bold">{{ __('reports.'.$type) }} @if (!in_array($type, ['finance','aging'], true)) · {{ $type==='admissions' ? array_sum($stages) : $page->total() }} @endif</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $branch->name }} · {{ $type === 'aging' ? __('reports.today', ['date' => $to]) : $from.' – '.$to }}</p>
            </div>
            @if ($exports)
                <div>
                    <div class="flex flex-wrap gap-4">
                        @foreach ($exports as $format=>$url)
                            <a class="inline-flex min-h-11 items-center font-medium text-emerald-800 underline" href="{{ $url }}">{{ __('reports.download',['format'=>strtoupper($format)]) }}</a>
                        @endforeach
                    </div>
                    <p class="text-xs text-slate-600">{{ __('reports.expiry') }}</p>
                </div>
            @endif
        </div>
        <p class="text-sm text-slate-600">{{ __('reports.help_'.$type) }}</p>
        @if ($type==='admissions')
            <dl class="space-y-3">
                @foreach ($stages as $label=>$value)
                    <div class="grid grid-cols-2 items-center gap-2 sm:grid-cols-4">
                        <dt>{{ $label }}</dt>
                        <dd class="flex items-center gap-3 sm:col-span-3">
                            <meter min="0" max="{{ max(1,array_sum($stages)) }}" value="{{ $value }}" class="h-5 w-full min-w-0" aria-label="{{ $label }}"></meter>
                            <strong class="w-12 text-end tabular-nums">{{ $value }}</strong>
                        </dd>
                    </div>
                @endforeach
            </dl>
        @elseif ($type === 'aging')
            @if (end($rows)[1] > 0)
                <p role="alert" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{{ __('reports.review') }}</p>
            @endif
            <table class="w-full text-start text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="py-3 text-start" scope="col">{{ $headers[0] }}</th>
                        <th class="px-2 text-end" scope="col">{{ $headers[1] }}</th>
                        <th class="text-end" scope="col">{{ __('reports.rupees') }}</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($rows as [$label, $count, $amount])
                    <tr class="border-t border-slate-200 {{ $loop->index === 5 ? 'bg-emerald-50 font-bold text-emerald-900' : '' }}">
                        <th class="py-3 text-start font-medium" scope="row">{{ $label }}</th>
                        <td class="px-2 text-end tabular-nums">{{ $count }}</td>
                        <td class="text-end tabular-nums">{{ $amount === '' ? '' : trim(\App\Support\Money::fromPaisa($amount)->format('')) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @else
            <div tabindex="0" role="region" aria-label="{{ __('reports.'.$type) }}" class="overflow-x-auto">
                <table class="w-full text-start text-sm">
                    <thead class="bg-slate-50"><tr>@foreach ($headers as $heading)<th class="p-3 text-start" scope="col">{{ $heading }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr class="border-t border-slate-200">@foreach ($row as $cell)<td class="p-3 tabular-nums">{{ $cell }}</td>@endforeach</tr>
                        @empty
                            <tr><td class="py-6 text-slate-600" colspan="{{ count($headers) }}">{{ __('reports.empty') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @isset($page){{ $page->links() }}@endisset
        @endif
    </section>
</div>
@endsection
