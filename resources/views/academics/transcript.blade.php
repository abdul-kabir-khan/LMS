<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8">
<style>
body { font: 11pt "DejaVu Sans"; color: #163735; margin: 25pt }
h1 { color: #076654; border-bottom: 2pt solid #076654 }
table { border-collapse: collapse; width: 100%; margin: 22pt 0 }
th,td { padding: 7pt; border-bottom: 1px solid #cbdfda; text-align: left; overflow-wrap: break-word }
th { background-color: #e5f5ef }
</style></head><body>
{{ config('app.name') }} · {{ $result->created_at->format('d M Y') }}
<h1>{{ __('assessment.card') }}</h1>
<h2>{{ $enrollment->student->fullName() }}</h2>
<p>{{ $enrollment->student->student_no }} · {{ $enrollment->batch->course->name }} · {{ $enrollment->batch->code }}</p>
@include('academics.scores')
<strong>{{ __('assessment.total') }} &nbsp; {{ number_format($result->basis_points / 100, 2) }}% · {{ $result->grade }} · {{ __('assessment.'.($result->passed ? 'pass' : 'fail')) }}</strong>
</body></html>
