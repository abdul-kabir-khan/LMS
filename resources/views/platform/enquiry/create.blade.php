@extends('layouts.app')

@section('content')
<div class="max-w-2xl mx-auto py-12">
    <h1 class="text-2xl font-bold mb-6">Contact Us</h1>

    @if(session('status'))
        <div class="bg-green-100 border-green-400 text-green-700 px-4 py-3 rounded mb-6" role="alert">
            {{ __('enquiry_sent') . ', ' . e(session('name')) . '!' }}
        </div>
    @endif

    <form method="POST" action="{{ route('contact.store') }}" class="space-y-4">
        @csrf

        <div>
            <label class="block text-sm font-medium mb-1" for="name">Name</label>
            <input type="text" name="name" id="name" required
                   class="mt-1 block w-full rounded border border-gray-300 shadow-sm focus:ring-primary-500 focus:border-primary-500 sm:text-sm"
                   value="{{ old('name') }}">
        </div>

        <div>
            <label class="block text-sm font-medium mb-1" for="email">Email</label>
            <input type="email" name="email" id="email" required
                   class="mt-1 block w-full rounded border border-gray-300 shadow-sm focus:ring-primary-500 focus:border-primary-500 sm:text-sm"
                   value="{{ old('email') }}">
        </div>

        <div>
            <label class="block text-sm font-medium mb-1" for="phone">Phone (optional)</label>
            <input type="tel" name="phone" id="phone"
                   class="mt-1 block w-full rounded border border-gray-300 shadow-sm focus:ring-primary-500 focus:border-primary-500 sm:text-sm"
                   value="{{ old('phone') }}">
        </div>

        <div>
            <label class="block text-sm font-medium mb-1" for="subject">Subject</label>
            <input type="text" name="subject" id="subject" required
                   class="mt-1 block w-full rounded border border-gray-300 shadow-sm focus:ring-primary-500 focus:border-primary-500 sm:text-sm"
                   value="{{ old('subject') }}">
        </div>

        <div>
            <label class="block text-sm font-medium mb-1" for="message">Message</label>
            <textarea name="message" id="message" rows="5"
                      class="mt-1 block w-full rounded border border-gray-300 shadow-sm focus:ring-primary-500 focus:border-primary-500 sm:text-sm resize-none">{{ old('message') }}</textarea>
        </div>

        <div class="flex justify-end space-x-3">
            <button type="submit"
                    class="inline-flex px-4 py-2 border border-primary-600 rounded-md shadow-sm text-sm font-medium text-primary-600 bg-white hover:bg-primary-50">
                Send
            </button>
            <a href="{{ url('/catalog') }}"
               class="inline-flex px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
                Cancel
            </a>
        </div>
    </form>
</div>
@endsection