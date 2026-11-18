@extends('layouts.app')

@section('title', __('admissions.application.heading').' · '.config('app.name'))

@php
    $field = 'mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-emerald-700 focus:outline focus:outline-2 focus:outline-offset-0 focus:outline-emerald-700';
    $label = 'block text-sm font-medium text-slate-800';
    $error = 'mt-1 text-sm text-red-700';
@endphp

@section('content')
    <div class="max-w-2xl">
        <p class="text-sm font-medium uppercase tracking-wide text-emerald-700">{{ __('ui.applicant.eyebrow') }}</p>
        <h1 class="mt-3 text-3xl font-bold tracking-tight text-slate-900">{{ __('admissions.application.heading') }}</h1>
        <p class="mt-3 text-base leading-relaxed text-slate-600">{{ __('admissions.application.intro') }}</p>

        @if ($courses->isEmpty())
            <p class="mt-8 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                {{ __('admissions.application.no_courses') }}
            </p>
        @else
            <form method="POST" action="{{ route('applicant.application.store') }}" enctype="multipart/form-data" class="mt-8 rounded-xl border border-slate-200 bg-white p-6">
                @csrf

                <div>
                    <label for="course_id" class="{{ $label }}">{{ __('admissions.application.course') }}</label>
                    <select id="course_id" name="course_id" required
                            @class([$field, 'border-red-500' => $errors->has('course_id')])>
                        <option value="">{{ __('admissions.application.choose_course') }}</option>
                        @foreach ($courses as $course)
                            <option value="{{ $course->id }}" @selected((int) old('course_id', $selectedCourseId) === $course->id)>
                                {{ $course->code }} · {{ $course->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('course_id') <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>

                <fieldset class="mt-8">
                    <legend class="text-base font-semibold text-slate-900">{{ __('admissions.application.documents') }}</legend>
                    <p class="mt-1 text-sm text-slate-600">{{ __('admissions.application.documents_hint') }}</p>

                    <div class="mt-5 space-y-5">
                        @foreach (\App\Modules\Admissions\Enums\ApplicationDocumentType::cases() as $type)
                            <div>
                                <label for="{{ $type->value }}" class="{{ $label }}">
                                    {{ $type->getLabel() }}
                                    <span class="ms-1 text-xs font-normal text-slate-500">{{ __('admissions.application.optional') }}</span>
                                </label>
                                <input id="{{ $type->value }}" name="{{ $type->value }}" type="file" accept=".pdf,.jpg,.jpeg,.png"
                                       @class([$field, 'border-red-500' => $errors->has($type->value)])>
                                @error($type->value) <p class="{{ $error }}">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                </fieldset>

                @error('documents') <p class="mt-4 {{ $error }}">{{ $message }}</p> @enderror

                <button type="submit" class="mt-8 w-full rounded-md bg-emerald-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                    {{ __('admissions.application.submit') }}
                </button>
            </form>
        @endif
    </div>
@endsection
