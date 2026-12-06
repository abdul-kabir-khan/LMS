@use('App\Support\Money')

<x-filament-panels::page>
    @php($fieldClass = 'rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-white/20 dark:bg-white/5')

    <div class="flex flex-wrap items-end gap-4">
        <label class="flex flex-col gap-1 text-sm">
            <span class="font-medium">{{ __('finance.report.from') }}</span>
            <input type="date" wire:model.live="from"
                   class="{{ $fieldClass }}">
        </label>

        <label class="flex flex-col gap-1 text-sm">
            <span class="font-medium">{{ __('finance.report.to') }}</span>
            <input type="date" wire:model.live="to"
                   class="{{ $fieldClass }}">
        </label>

        @if (count($branchOptions) > 1)
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-medium">{{ __('finance.report.branch') }}</span>
                <select wire:model.live="branchId"
                        class="{{ $fieldClass }}">
                    <option value="">{{ __('finance.report.all_branches') }}</option>
                    @foreach ($branchOptions as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        @endif
    </div>

    <p class="text-sm text-gray-500 dark:text-gray-400">
        @if ($branchName === null)
            {{ __('finance.report.range', ['from' => $fromDate, 'to' => $toDate]) }}
        @else
            {{ __('finance.report.range_branch', ['from' => $fromDate, 'to' => $toDate, 'branch' => $branchName]) }}
        @endif
    </p>

    @if ($report['any_variance'])
        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
            <p class="text-sm text-red-600 dark:text-red-500">{{ __('finance.report.variance_detected') }}</p>
        </div>
    @else
        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
            <p class="text-sm text-green-600 dark:text-green-500">{{ __('finance.report.ledger_reconciles') }}</p>
        </div>
    @endif

    <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left dark:bg-white/5">
                <tr>
                    <th class="p-3 font-medium">{{ __('finance.report.account') }}</th>
                    <th class="p-3 text-right font-medium">{{ __('finance.report.ledger_credit') }}</th>
                    <th class="p-3 text-right font-medium">{{ __('finance.report.source_credit') }}</th>
                    <th class="p-3 text-right font-medium">{{ __('finance.report.credit_var') }}</th>
                    <th class="p-3 text-right font-medium">{{ __('finance.report.ledger_debit') }}</th>
                    <th class="p-3 text-right font-medium">{{ __('finance.report.source_debit') }}</th>
                    <th class="p-3 text-right font-medium">{{ __('finance.report.debit_var') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['variances'] as $variance)
                    <tr class="border-t border-gray-100 dark:border-white/10">
                        <td class="p-3">{{ __('finance.report.account_labels.'.$variance['account']) }}</td>
                        <td class="p-3 text-right">{{ Money::fromPaisa($variance['ledger_credit_paisa'])->format() }}</td>
                        <td class="p-3 text-right">{{ Money::fromPaisa($variance['source_credit_paisa'])->format() }}</td>
                        <td class="p-3 text-right">{{ Money::fromPaisa($variance['credit_variance_paisa'])->format() }}</td>
                        <td class="p-3 text-right">{{ Money::fromPaisa($variance['ledger_debit_paisa'])->format() }}</td>
                        <td class="p-3 text-right">{{ Money::fromPaisa($variance['source_debit_paisa'])->format() }}</td>
                        <td class="p-3 text-right">{{ Money::fromPaisa($variance['debit_variance_paisa'])->format() }}</td>
                    </tr>
                @endforeach
                @if ($report['variances'] === [])
                    <tr>
                        <td class="p-3 font-medium" colspan="7">{{ __('finance.report.no_variances') }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>
</x-filament-panels::page>