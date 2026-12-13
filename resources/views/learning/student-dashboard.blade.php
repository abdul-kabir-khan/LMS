@extends('layouts.student')

@section('content')
<div class="p-6 max-w-2xl mx-auto">
    <h1 class="text-2xl font-bold mb-6">My Courses</h1>

    @foreach ($enrollments as $enrollment)
        <div class="bg-white rounded-lg shadow-sm p-6 mb-4 animate-in fade-in">
            <h2 class="text-lg font-medium">{{ $enrollment->batch?->name ?? $enrollment->batch?->code }}</h2>
            
            <p class="text-sm text-muted-foreground mb-4">
                {{ $enrollment->batch->code }} • {{ $enrollment->batch->start_date ? string_date($enrollment->batch->start_date) : 'TBD' }}
            </p>
            
            <!-- Deep Link to Moodle Course (SSO route pending) -->
            @if($enrollment->moodle_course_id)
            <div class="mt-4">
                <a href="{{ $learningService->deepLinkMoodleCourse((int) $enrollment->student_id, (string) $enrollment->moodle_course_id) }}" 
                   class="btn btn-primary btn-sm"
                   target="_blank"
                   rel="noopener noreferrer">
                    <span class="inline-flex items-center">
                        <svg class="h-4 w-4 mr-2" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                            <circle cx="9" cy="7" r="4"/>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 0-4-4H4a4 4 0 0 0-4 4v10"/>
                        </svg>
                        Start Learning in Moodle
                    </span>
                </a>
                <p class="text-xs text-muted-foreground mt-1">
                    Moodle course: {{ $enrollment->moodle_course_id }}
                </p>
                <p class="text-xs text-info mt-2">
                    Uses single sign-on when configured, otherwise redirects to Moodle login
                </p>
            </div>
            @endif
        </div>
    @empty
        <p class="text-muted-foreground">No active enrollments found.</p>
    @endforeach
</div>
@endsection

@push('scripts')
<script>
// Initialize any client-side behavior for course cards
document.querySelectorAll('a[target="_blank"]').forEach(link => {
    link.addEventListener('click', function() {
        // Track the deep link click for analytics
        console.log('Deep link clicked:', this.href);
    });
});
</script>
@endpush