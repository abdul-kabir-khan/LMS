<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><style>
body { border: 5pt double #98703a; text-align: center; font: 13pt "DejaVu Sans"; color: #173e39; padding: 30pt }
h1 { font: 32pt "DejaVu Serif"; letter-spacing: 3pt }
h2 { font: 23pt "DejaVu Serif"; color: #096655; margin: 12pt 0 }
footer { margin-top: 27pt; font-size: 9pt }
</style></head><body>
<strong>{{ config('app.name') }}</strong>
<h1>{{ __('assessment.certificate') }}</h1>
{{ __('assessment.confirms') }}
<h2>{{ $item->student_name }}</h2>
{{ __('assessment.completed') }}
<h2>{{ $item->course_name }}</h2>
<footer>
{{ __('assessment.issued_on') }} {{ $item->issued_at->format('d M Y') }} · {{ __('assessment.serial') }} {{ $item->serial }}
<p><a href="{{ route('certificate.verify', $item->serial) }}">{{ route('certificate.verify', $item->serial) }}</a></p>
</footer>
</body></html>
