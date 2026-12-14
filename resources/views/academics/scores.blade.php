<table class="w-full text-left tabular-nums">
    <thead>
        <tr>
            @foreach (['exam', 'marks', 'max', 'weight'] as $column)
                <th scope="col" class="p-2">{{ __('assessment.'.$column) }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($result->details as $part)
            <tr class="border-t border-slate-200">
                <td class="p-2">{{ $part['title'] }}</td>
                <td class="p-2">{{ $part['score'] ?? __('assessment.absent') }}</td>
                <td class="p-2">{{ $part['max'] }}</td>
                <td class="p-2">{{ $part['weight'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
