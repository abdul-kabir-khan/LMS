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
        'due_date' => 'Final due date',
        'next_due' => 'Next due',
        'installments' => 'Installment plan',
        'installments_option' => ':count payment|:count payments',
        'installments_hint' => 'The payable amount is split evenly; any remaining paisa lands on the last installment.',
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

    'report' => [
        'title' => 'Ledger Reconciliation',
        'from' => 'From',
        'to' => 'To',
        'all_branches' => 'All branches',
        'branch' => 'Branch',
        // A printed figure has to say whose money it is, so the scope is part of
        // the line rather than a column header further down.
        'range' => 'Range :from to :to for all branches',
        'range_branch' => 'Range :from to :to for :branch',
        'collections' => 'Collected',
        'refunds' => 'Refunded',
        'net_revenue' => 'Net revenue',
        'debit' => 'Debit',
        'credit' => 'Credit',
        'variance_detected' => 'Variance detected – ledger does not reconcile with payments and approved refunds.',
        'ledger_reconciles' => 'Ledger reconciles with payments and approved refunds.',
        'account' => 'Account',
        'ledger_credit' => 'Ledger credit',
        'source_credit' => 'Source credit',
        'credit_var' => 'Credit variance',
        'ledger_debit' => 'Ledger debit',
        'source_debit' => 'Source debit',
        'debit_var' => 'Debit variance',
        'no_variances' => 'No variance – ledger reconciles.',
        'account_labels' => [
            'fee_revenue' => 'Fee revenue',
            'refund' => 'Refund',
            'gateway_fee' => 'Gateway fee',
        ],
    ],

    'reconciliation' => [
        'title' => 'Ledger Reconciliation',
    ],

    'refund' => [
        'label' => 'Refund',
        'plural' => 'Refunds',
        'invoice' => 'Invoice',
        'student' => 'Student',
        'payment' => 'Refunded payment',
        'amount' => 'Amount (PKR)',
        'amount_hint' => 'Paid on this invoice: :amount, less any approved refunds.',
        'reason' => 'Reason',
        'status' => 'Status',
        'request' => 'Request refund',
        'requested' => 'Refund of :amount requested; it needs a second person to approve it.',
        'requested_by' => 'Requested by',
        'approved_by' => 'Approved by',
        'pending' => 'Pending',
        'processed_at' => 'Processed at',
        'approve' => 'Approve',
        'approved' => 'Refund approved',
        'reject' => 'Reject',
        'rejected' => 'Refund rejected',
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

    'installment' => [
        'label' => 'Installment',
        'plural' => 'Installments',
        'sequence' => '#',
        'due_date' => 'Due date',
        'amount' => 'Amount',
        'paid' => 'Paid',
        'outstanding' => 'Outstanding',
        'status' => 'Status',
    ],

    'installment_status' => [
        'pending' => 'Pending',
        'partial' => 'Partly paid',
        'paid' => 'Paid',
    ],

    'aging' => [
        'bucket' => 'Age',
        'current' => 'Not yet due',
        '1-30' => '1–30 days',
        '31-60' => '31–60 days',
        '61-90' => '61–90 days',
        '90+' => 'Over 90 days',
        'count' => 'Installments',
        'amount' => 'Outstanding',
    ],

    'payment_method' => [
        'cash' => 'Cash',
        'bank' => 'Bank transfer',
        'gateway' => 'Online payment',
    ],
];
