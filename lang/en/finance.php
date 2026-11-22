<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Finance module strings
|--------------------------------------------------------------------------
|
| All money values are integers in paisa (ADR-011). UI shows rupees via the
| Money value object; these strings are labels, reasons and hints only.
|
*/

return [
    'invoice' => [
        'label' => 'Invoice',
        'plural' => 'Invoices',
        'number' => 'Invoice no.',
        'enrollment' => 'Enrollment',
        'enrollment_hint' => 'Choose an enrollment that does not yet have an issued invoice.',
        'issued' => 'Invoice :number issued.',
        'issued_title' => 'Invoice :number issued.',
        'void' => 'Void',
        'voided' => 'Invoice voided.',
        'not_voidable' => 'Only an issued invoice can be voided.',
        'cannot_void_with_payments' => 'This invoice has recorded payments, so it can no longer be voided.',
        'amount' => 'Amount (PKR)',
        'paid' => 'Paid',
        'outstanding' => 'Outstanding',
        'amount_hint' => 'The authoritative total, derived from the fee assignment.',
        'status' => 'Status',
        'issued_at' => 'Issued on',
        'due_date' => 'Due date',
        'student_no' => 'Student no.',
        'issue' => 'Issue invoice',
        'refresh_list' => 'Refresh list',
    ],

    'invoice_status' => [
        'draft' => 'Draft',
        'issued' => 'Issued',
        'paid' => 'Paid',
        'void' => 'Void',
    ],

    'discount' => [
        'label' => 'Discount request',
        'plural' => 'Discount requests',
        'enrollment' => 'Enrollment',
        'type' => 'Type',
        'fixed_value' => 'Amount (PKR)',
        'percent_value' => 'Percentage',
        'value' => 'Value',
        'percent_amount' => ':value%',
        'value_hint' => 'For a fixed discount this is the rupee amount; for a percentage it is the percent (e.g. 10 for 10%).',
        'reason' => 'Reason',
        'status' => 'Status',
        'requested_by' => 'Requested by',
        'approved_by' => 'Approved by',
        'pending' => 'Pending approval',
        'request' => 'Request discount',
        'requested' => 'Discount request submitted.',
        'approve' => 'Approve',
        'approved' => 'Discount approved and applied to the invoice.',
        'reject' => 'Reject',
        'rejection_note' => 'Rejection note',
        'rejected' => 'Discount rejected.',
    ],

    'discount_status' => [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ],

    'discount_type' => [
        'fixed' => 'Fixed amount',
        'percent' => 'Percentage',
    ],

    'payment' => [
        'record' => 'Record payment',
        'recorded' => 'Payment of :amount recorded.',
        'amount' => 'Amount (PKR)',
        'method' => 'Method',
        'paid_at' => 'Paid on',
        'reference' => 'Reference',
        'outstanding_hint' => 'Outstanding on this invoice: :amount.',
    ],

    'receipt' => [
        'label' => 'Receipt',
        'plural' => 'Receipts',
        'title' => 'Receipt :number',
        'number' => 'Receipt no.',
        'issued_at' => 'Issued on',
        'student' => 'Student',
        'invoice' => 'Invoice',
        'method' => 'Method',
        'reference' => 'Reference',
        'collected_by' => 'Collected by',
        'no_collector' => 'Online payment',
        'amount' => 'Amount paid',
        'issue' => 'Issue receipt',
        'issued' => 'Receipt issued: :number',
        'download' => 'Download PDF',
        'footer' => 'This is a computer-generated receipt. No signature is required.',
    ],

    'payment_method' => [
        'cash' => 'Cash',
        'bank' => 'Bank transfer',
        'gateway' => 'Online payment',
    ],
];
