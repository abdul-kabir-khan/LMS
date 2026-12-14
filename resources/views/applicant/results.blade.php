@if ($result = $enrollment->result)
    <section class="border-t border-slate-200 p-5 text-sm">
        <div class="flex flex-wrap justify-between gap-2">
            <h4 class="font-bold">{{ __('assessment.card') }}</h4>
            <strong>{{ number_format($result->basis_points / 100, 2) }}% · {{ $result->grade }} · {{ __('assessment.'.($result->passed ? 'pass' : 'fail')) }}</strong>
        </div>
        <div class="my-4 overflow-x-auto">
            @include('academics.scores')
        </div>
        <div class="flex flex-wrap gap-4 text-emerald-800">
            <a class="underline" href="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('applicant.results.download', now()->addMinutes(10), ['enrollment' => $enrollment, 'document' => 'transcript']) }}">{{ __('assessment.download') }}</a>
            @if ($credential = $enrollment->certificate)
                @if ($credential->revoked_at)
                    <strong class="text-red-800">{{ __('assessment.revoked') }}</strong>
                @else
                    <a class="underline" href="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('applicant.results.download', now()->addMinutes(10), ['enrollment' => $enrollment, 'document' => 'certificate', 'serial' => $credential->serial]) }}">{{ __('assessment.certificate_pdf') }}</a>
                    <a class="underline" href="{{ route('certificate.verify', $credential->serial) }}">{{ __('assessment.check') }}</a>
                @endif
            @endif
        </div>
        <p class="mt-2 text-xs text-slate-600">{{ __('student_account.expiry') }}</p>
    </section>
@endif
