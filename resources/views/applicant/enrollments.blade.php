<section class="mt-8 space-y-4" aria-labelledby="my-courses">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="my-courses" class="text-xl font-bold">{{ __('student_account.heading') }}</h2>
        <span class="text-sm text-slate-600">{{ $student->student_no }}</span>
    </div>
    @forelse ($student->enrollments as $enrollment)
        <article class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div class="bg-emerald-50 p-5">
                <h3 class="font-semibold text-emerald-950">{{ $enrollment->batch?->course?->name }}</h3>
                <p class="mt-1 text-sm text-emerald-900">
                    {{ $enrollment->batch?->code }} · {{ $enrollment->status->getLabel() }}
                    @if ($enrollment->batch?->start_date)
                        · {{ __('student_account.starts', ['date' => $enrollment->batch->start_date->format('d M Y')]) }}
                    @endif
                </p>
            </div>
            @include('applicant.attendance', ['overview' => $attendance[$enrollment->id]])
            @if ($snapshots->has($enrollment->id) || in_array($enrollment->id, $availableCourses, true))
                <section class="space-y-2 border-t border-slate-200 p-5 text-sm">
                    <h4 class="font-semibold">{{ __('reports.progress') }}</h4>
                    @if ($reading = $snapshots->get($enrollment->id))
                        <p>{{ __('reports.completion') }} {{ $reading->completion_percent === null ? '—' : $reading->completion_percent.'%' }} · {{ $reading->captured_at->format('d M Y') }}</p>
                        <p>{{ __('reports.last_access') }} {{ $reading->last_access_at?->copy()->setTimezone($timezone)->format('d M Y H:i') ?? '—' }}</p>
                    @endif
                    @if (in_array($enrollment->id, $availableCourses, true))
                        <a class="inline-flex min-h-11 items-center font-semibold text-emerald-800 underline" href="{{ route('applicant.learning', $enrollment) }}">{{ __('reports.open') }}</a>
                    @endif
                </section>
            @endif
            @include('applicant.results')
            @forelse ($invoices->get($enrollment->id, []) as $invoice)
                @php($balance = $invoice->outstanding())
                @php($next = $invoice->nextDueInstallment())
                <div class="border-t border-slate-200 p-5 text-sm">
                    <p class="font-semibold">{{ __('student_account.invoice', ['number' => $invoice->number]) }}</p>
                    <dl class="mt-3 grid gap-3 sm:grid-cols-3">
                        @foreach (['total' => $invoice->total(), 'paid' => $invoice->paid(), 'balance' => $balance] as $label => $value)
                            <div>
                                <dt class="text-slate-600">{{ __('student_account.'.$label) }}</dt>
                                <dd class="mt-1 font-semibold tabular-nums">{{ $value->format() }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    @if ($balance->isPositive())
                        <p class="mt-4 rounded-md bg-amber-50 p-3 text-amber-950">
                            {{ __('student_account.next', ['amount' => ($next?->outstanding() ?? $balance)->format(), 'date' => ($next?->due_date ?? $invoice->due_date)->format('d M Y')]) }}
                        </p>
                    @else
                        <p class="mt-4 font-medium text-emerald-800">{{ __('student_account.settled') }}</p>
                    @endif
                    @if ($invoice->payments->isNotEmpty())
                        <h4 class="mt-5 font-semibold">{{ __('student_account.payments') }}</h4>
                        <ul class="mt-2 divide-y divide-slate-200">
                            @foreach ($invoice->payments as $payment)
                                <li class="py-3">
                                    <div class="flex flex-wrap justify-between gap-2">
                                        <span>{{ $payment->paid_at->copy()->setTimezone($timezone)->format('d M Y') }} · {{ $payment->method->getLabel() }}</span>
                                        <strong>{{ $payment->amount()->format() }}</strong>
                                    </div>
                                    @foreach ($payment->receipts as $receipt)
                                        @if ($receipt->pdf_file_id)
                                            <a class="mt-2 block break-words text-emerald-800 underline" href="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('applicant.receipts.download', now()->addMinutes(10), ['receipt' => $receipt]) }}">
                                                {{ $receipt->isCredit() ? __('student_account.credit', ['number' => $receipt->number, 'amount' => $receipt->refund?->amount()->format()]) : __('student_account.receipt', ['number' => $receipt->number]) }}
                                            </a>
                                        @endif
                                    @endforeach
                                </li>
                            @endforeach
                        </ul>
                        @if ($invoice->payments->contains(fn ($payment) => $payment->receipts->isNotEmpty()))
                            <p class="text-xs text-slate-600">{{ __('student_account.expiry') }}</p>
                        @endif
                    @endif
                </div>
            @empty
                <p class="p-5 text-sm text-slate-600">{{ __('student_account.awaiting') }}</p>
            @endforelse
        </article>
    @empty
        <p class="text-sm text-slate-600">{{ __('student_account.no_batch') }}</p>
    @endforelse
</section>
