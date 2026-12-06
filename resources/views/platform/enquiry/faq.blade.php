@extends('layouts.app')

@section('content')
<div class="max-w-2xl mx-auto py-12">
    <h1 class="text-2xl font-bold mb-8">Frequently Asked Questions</h1>

    <div class="space-y-6">
        <div>
            <h2 class="text-lg font-medium mb-3">General</h2>
            <dl class="space-y-2">
                <div>
                    <dt class="font-medium">How do I apply for a course?</dt>
                    <dd>Visit the catalog, select a course, and click \"Apply\". You'll need to register or log in, then complete the application form with required documents.</dd>
                </div>
                <div>
                    <dt class="font-medium">How can I contact the institute?</dt>
                    <dd>Use the contact form on this page. Your enquiry will be sent to the branch administrators and recorded for follow-up.</dd>
                </div>
            </dl>
        </div>

        <div>
            <h2 class="text-lg font-medium mb-3">Admissions</h2>
            <dl class="space-y-2">
                <div>
                    <dt class="font-medium">What documents are required for application?</dt>
                    <dd>Photo, CNIC/B-form, and last transcript (PDF/JPG/PNG, max 5 MB each).</dd>
                </div>
                <div>
                    <dt class="font-medium">How long is the application valid?</dt>
                    <dd>Applications are valid for 30 days from submission. After that, a fresh application is needed.</dd>
                </div>
            </dl>
        </div>

        <div>
            <h2 class="text-lg font-medium mb-3">Finance</h2>
            <dl class="space-y-2">
                <div>
                    <dt class="font-medium">What payment methods are accepted?</dt>
                    <dd>Cash, bank transfer, and online via Safepay gateway. All payments are recorded in the ledger.</dd>
                </div>
                <div>
                    <dt class="font-medium">Can I pay in installments?</dt>
                    <dd>Yes, installment plans are generated on enrollment and sum to the payable amount.</dd>
                </div>
            </dl>
        </div>
    </div>
</div>
@endsection