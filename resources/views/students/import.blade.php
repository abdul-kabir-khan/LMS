@extends('layouts.app')
@section('content')
<div class="mx-auto max-w-2xl space-y-6">
    <a class="text-emerald-800 underline" href="{{ \App\Modules\Students\Filament\Resources\Students\StudentResource::getUrl('index', panel: 'admin') }}">{{ __('imports.return') }}</a>
    <h1 class="text-2xl font-bold">{{ __('imports.title') }}</h1>
    @if($result = session('import_results'))
        <div class="rounded-lg bg-white p-4" role="status">
            <strong>{{ __('imports.summary', ['created' => $result['created'], 'skipped' => $result['skipped']]) }}</strong>
            @foreach($result['errors'] as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif
    <p>{{ __('imports.guide', ['id' => $branchId]) }}</p>
    <form method="POST" enctype="multipart/form-data" action="{{ route('students.import.store') }}" class="space-y-4">
        @csrf
        <label class="block font-medium" for="file">{{ __('imports.file') }}</label>
        <input type="file" name="file" id="file" required accept=".csv" class="block w-full">
        @error('file') <p class="text-red-700" role="alert">{{ $message }}</p> @enderror
        <label class="block"><input type="checkbox" required> {{ __('imports.confirm') }}</label>
        <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2 text-white">{{ __('imports.title') }}</button>
    </form>
</div>
@endsection
