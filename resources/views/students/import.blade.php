@extends('layouts.app')

@section('content')
<div class="max-w-2xl mx-auto py-12">
    <h1 class="text-2xl font-bold mb-6">Bulk Student Import</h1>

    @if(session('status'))
        <div class="bg-green-100 border-green-400 text-green-700 px-4 py-3 rounded mb-6" role="alert">
            {{ session('status') }}
        </div>
    @endif

    @if(session('import_results'))
        <div class="bg-blue-100 border-blue-400 text-blue-700 px-4 py-3 rounded mb-6" role="alert">
            <strong>Import Results:</strong><br>
            Created: {{ session('import_results.created') }}&nbsp;&nbsp;&nbsp;
            Skipped: {{ session('import_results.skipped') }}
        </div>
    @endif

    @if(session('import_errors') && count(session('import_errors')) > 0)
        <div class="bg-red-100 border-red-400 text-red-700 px-4 py-3 rounded mb-6" role="alert">
            <strong>Errors:</strong><br>
            {{ implode('<br>', array_slice(session('import_errors'), 0, 5)) }}
            @if(count(session('import_errors')) > 5)
                ... and {{ count(session('import_errors')) - 5 }} more
            @endif
        </div>
    @endif

    <form method="POST" enctype="multipart/form-data" action="{{ route('students.import.store') }}" class="space-y-4">
        @csrf

        <div>
            <label class="block text-sm font-medium mb-1" for="file">CSV/Excel File</label>
            <input type="file" name="file" id="file" required
                   class="mt-1 block w-full rounded border border-gray-300 shadow-sm focus:ring-primary-500 focus:border-primary-500 sm:text-sm">
            <p class="text-xs text-gray-500 mt-1">CSV must contain columns: branch_id, first_name, last_name, email, student_no (optional). Max 10MB.</p>
        </div>

        <div class="flex justify-end">
            <button type="submit"
                    class="inline-flex px-4 py-2 border border-primary-600 rounded-md shadow-sm text-sm font-medium text-primary-600 bg-white hover:bg-primary-50">
                Import Students
            </button>
            <a href="{{ url('/students') }}"
               class="inline-flex px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 ml-2">
                Cancel
            </a>
        </div>
    </form>
</div>
@endsection