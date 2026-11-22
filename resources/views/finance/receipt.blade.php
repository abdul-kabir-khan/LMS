<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('finance.receipt.title', ['number' => $receipt->number]) }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111827; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; margin-top: 18px; }
        th, td { text-align: left; padding: 8px 0; border-bottom: 1px solid #e5e7eb; }
        th { width: 45%; color: #6b7280; font-weight: normal; }
        .total { font-size: 15px; font-weight: bold; }
        .footer { margin-top: 24px; font-size: 10px; color: #6b7280; }
    </style>
</head>
<body>
    <h1>{{ config('app.name') }}</h1>
    <div class="muted">{{ $receipt->branch?->name }}</div>

    <table>
        <tr>
            <th>{{ __('finance.receipt.number') }}</th>
            <td>{{ $receipt->number }}</td>
        </tr>
        <tr>
            <th>{{ __('finance.receipt.issued_at') }}</th>
            <td>{{ $receipt->issued_at?->toDateString() }}</td>
        </tr>
        <tr>
            <th>{{ __('finance.receipt.student') }}</th>
            <td>
                {{ $receipt->payment?->invoice?->enrollment?->student?->student_no }}
                — {{ $receipt->payment?->invoice?->enrollment?->student?->fullName() }}
            </td>
        </tr>
        <tr>
            <th>{{ __('finance.receipt.invoice') }}</th>
            <td>{{ $receipt->payment?->invoice?->number }}</td>
        </tr>
        <tr>
            <th>{{ __('finance.receipt.method') }}</th>
            <td>{{ $receipt->payment?->method?->getLabel() }}</td>
        </tr>
        <tr>
            <th>{{ __('finance.receipt.reference') }}</th>
            <td>{{ $receipt->payment?->reference }}</td>
        </tr>
        <tr>
            <th>{{ __('finance.receipt.collected_by') }}</th>
            <td>{{ $receipt->payment?->recorder?->name ?? __('finance.receipt.no_collector') }}</td>
        </tr>
        <tr>
            <th class="total">{{ __('finance.receipt.amount') }}</th>
            <td class="total">{{ $receipt->payment?->amount()->format() }}</td>
        </tr>
    </table>

    <p class="footer">{{ __('finance.receipt.footer') }}</p>
</body>
</html>
