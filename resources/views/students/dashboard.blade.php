@extends('layouts.app')

@section('content')
<div class="max-w-2xl mx-auto p-6">
    <h1 class="text-2xl font-bold mb-6">Student Dashboard</h1>

    <!-- Fee Statement -->
    <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
        <h2 class="text-lg font-medium mb-4">Fee Statement</h2>
        <p class="text-muted-foreground">Outstanding balance: <span class="text-red-600 font-medium">$0.00</span></p>
        <ul class="list-disc pl-5">
            <li>Current term: Fall 2026</li>
            <li>Due date: December 15, 2026</li>
            <li>Payment status: <span class="text-green-600">Paid</span></li>
        </ul>
    </div>

    <!-- Attendance Detail -->
    <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
        <h2 class="text-lg font-medium mb-4">Attendance</h2>
        <p class="text-muted-foreground">Overall attendance: <span class="text-green-600">85%</span> <span class="text-sm text-muted-foreground">(above 75% threshold)</span></p>
        
        <div class="mt-4">
            <canvas id="attendanceChart" width="200" height="100" aria-label="Attendance chart: 75% present, 25% absent"></canvas>
        </div>
    </div>

    <!-- Results -->
    <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
        <h2 class="text-lg font-medium mb-4">Recent Results</h2>
        
        @if($recentResults->isNotEmpty())
        <ul class="list-disc pl-5">
            @foreach($recentResults as $result)
            <li class="mb-2">
                <strong>{{ $result->exam_title }}</strong> - {{ $result->percentage }}% 
                {{ $result->final_result ? '<span class="text-green-600"> Passed</span>' : '<span class="text-red-600"> Not passed</span>' }}
            </li>
            @endforeach
        </ul>
        @else
        <p class="text-muted-foreground">No results yet.</p>
        @endif
    </div>

    <!-- Certificates -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <h2 class="text-lg font-medium mb-4">Certificates</h2>
        
        @if($certificates->isNotEmpty())
        <ul class="list-disc pl-5">
            @foreach($certificates as $certificate)
            <li class="mb-2">
                <span>Certificate {{ $certificate->serial_number }}</span>
                {{ $certificate->issued_at ? ' • Issued: ' . $certificate->issued_at->diffForHumogens : '' }}
            </li>
            @endforeach
        </ul>
        @else
        <p class="text-muted-foreground">No certificates yet.</p>
        @endif
    </div>
</div>

@push('scripts')
<script>
    // Initialize dashboard charts and interactions
    const ctx = document.getElementById('attendanceChart').getContext('2d');
    const attendanceChart = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: ['Present', 'Absent'],
            datasets: [{
                data: [75, 25],
                backgroundColor: ['#10b981', '#ef4444']
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { position: 'bottom' }
            }
        }
    });
</script>
@endpush