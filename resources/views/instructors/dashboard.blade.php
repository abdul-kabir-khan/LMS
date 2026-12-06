@extends('layouts.app')

@section('content')
<div class="max-w-2xl mx-auto p-6">
    <h1 class="text-2xl font-bold mb-6">Instructor Dashboard</h1>

    <!-- Today's Sessions -->
    <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
        <h2 class="text-lg font-medium mb-4">Today's Sessions</h2>
        
        @if($todaySessions->isNotEmpty())
        <div class="space-y-3">
            @foreach($todaySessions as $session)
            <div class="p-4 rounded-lg border transition-colors hover:bg-gray-50">
                <h3 class="font-medium">{{ $session->topic }}</h3>
                <p class="text-sm text-muted-foreground">{{ $session->date->format('M d, Y') }} at {{ $session->starts_at }}</p>
                <p class="text-xs text-gray-500">Room: {{ $session->room }}</p>
            </div>
            @endforeach
        </div>
        @else
        <p class="text-muted-foreground">No sessions scheduled for today.</p>
        @endif
    </div>

    <!-- Marks Entry -->
    <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
        <h2 class="text-lg font-medium mb-4">Enter Marks</h2>
        
        <form wire:submit="enterMarks" class="space-y-4">
            <div>
                <label class="block text-sm font-medium mb-2">Select Exam</label>
                <select name="exam_id" class="mt-1 block w-full rounded border px-3 py-2">
                    <option value="">-- Select Exam --</option>
                    @foreach($availableExams as $exam)
                    <option value="{{ $exam->id }}">{{ $exam->title }}</option>
                    @endforeach
                </select>
            </div>
            
            <div>
                <label class="block text-sm font-medium mb-2">Student Marks</label>
                @foreach($students as $student)
                <div class="mt-2">
                    <span class="font-medium">{{ $student->name }}</span>
                    <input type="number" name="marks[{{ $student->id }}]" min="0" max="100" class="mt-1 block w-full rounded border px-3 py-2">
                </div>
                @endforeach
            </div>
            
            <button type="submit" class="btn btn-primary">
                Submit Marks
            </button>
        </form>
    </div>

    <!-- Attendance Summary -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <h2 class="text-lg font-medium mb-4">Attendance Overview</h2>
        
        <p class="text-muted-foreground">Overall attendance: {{ $overallAttendance }}%</p>
        
        <div class="mt-4">
            <canvas id="instructorChart" width="200" height="100" aria-label="Attendance overview chart"></canvas>
        </div>
    </div>
</div>

@push('scripts')
<script>
    // Initialize instructor chart
    const ctx = document.getElementById('instructorChart').getContext('2d');
    const instructorChart = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: ['Present', 'Absent'],
            datasets: [{
                label: 'Attendance',
                data: [75, 25],
                backgroundColor: ['#10b981', '#ef4444']
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { display: false }
            }
        }
    });
</script>
@endpush