@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-4xl p-6">
    <h1 class="mb-6 text-2xl font-bold">Exams</h1>

    @if ($exams->isEmpty())
        <p class="text-slate-600">No exams have been created yet.</p>
    @else
        <table class="min-w-full">
            <thead>
                <tr class="bg-slate-100">
                    <th class="p-3 text-left">Exam</th>
                    <th class="p-3 text-left">Session</th>
                    <th class="p-3 text-left">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($exams as $exam)
                    <tr class="border-b last:border-b-0">
                        <td class="p-3">{{ $exam->title }}</td>
                        <td class="p-3">
                            {{ $exam->session
                                ? $exam->session->date->format('Y-m-d').' · '.$exam->session->topic
                                : '—' }}
                        </td>
                        <td class="p-3">{{ $exam->status->value }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
