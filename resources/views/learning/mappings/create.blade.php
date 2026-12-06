@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-2xl p-6">
    <h1 class="mb-6 text-2xl font-bold">{{ __('learning.mapping.create_title') }}</h1>

    @if ($errors->any())
        <ul class="mb-4 rounded bg-red-50 p-3 text-red-700">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('learning.mappings.store') }}" class="space-y-4">
        @csrf

        @if ($canChooseBranch)
            <div>
                <label class="block text-sm font-medium" for="branch_id">{{ __('learning.mapping.branch_id') }}</label>
                <input id="branch_id" name="branch_id" type="number" required
                       value="{{ old('branch_id') }}" class="mt-1 block w-full rounded border px-3 py-2">
            </div>
        @else
            {{-- A branch actor claims for their own branch only. The branch is
                 shown, not posted: the controller takes it from the context. --}}
            <div>
                <span class="block text-sm font-medium">{{ __('learning.mapping.branch') }}</span>
                <p class="mt-1 block w-full rounded border bg-slate-100 px-3 py-2">
                    {{ $branch?->name ?? $branchId }}
                </p>
            </div>
        @endif

        <div>
            <label class="block text-sm font-medium" for="moodle_course_id">{{ __('learning.mapping.moodle_course_id') }}</label>
            <input id="moodle_course_id" name="moodle_course_id" type="text" required
                   value="{{ old('moodle_course_id') }}" class="mt-1 block w-full rounded border px-3 py-2">
        </div>

        <div>
            <label class="block text-sm font-medium" for="moodle_category_code">{{ __('learning.mapping.moodle_category_code') }}</label>
            <input id="moodle_category_code" name="moodle_category_code" type="text"
                   value="{{ old('moodle_category_code') }}" class="mt-1 block w-full rounded border px-3 py-2">
        </div>

        <div>
            <label class="block text-sm font-medium" for="ims_fee_structure_id">{{ __('learning.mapping.fee_structure_id') }}</label>
            <input id="ims_fee_structure_id" name="ims_fee_structure_id" type="number" required
                   value="{{ old('ims_fee_structure_id') }}" class="mt-1 block w-full rounded border px-3 py-2">
        </div>

        <button type="submit" class="btn btn-primary">{{ __('learning.mapping.claim') }}</button>
    </form>
</div>
@endsection
