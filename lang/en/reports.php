<?php

declare(strict_types=1);

return [
    'aging' => 'Outstanding fees by age',
    'lateness' => 'Days overdue', 'items' => 'Count', 'rupees' => 'Amount (Rs)',
    'bucket_current' => 'Due today or later', 'bucket_1-30' => '1–30 days', 'bucket_31-60' => '31–60 days',
    'bucket_61-90' => '61–90 days', 'bucket_90+' => 'Over 90 days', 'outstanding' => 'Total outstanding',
    'ledger_balance' => 'Invoice totals less net ledger payments', 'difference' => 'Difference',
    'mismatches' => 'Invoices to review', 'today' => 'Live balances on :date',
    'help_aging' => 'Each unpaid installment counts once. Older invoices without a schedule count once on their due date. The check compares every invoice with payments, approved refunds and ledger entries. Downloads use paisa.',
    'review' => 'Some invoices differ from their payment records or ledger. Review the branch reconciliation before using these figures.',
    'finance' => 'Finance summary', 'account' => 'Account or total', 'debit' => 'Debit (paisa)', 'credit' => 'Credit (paisa)',
    'amount' => 'Total (paisa)', 'collections' => 'Collections', 'refunds' => 'Refunds', 'net_revenue' => 'Net collections',
    'help_finance' => 'Branch totals for the selected accounting dates. Course and batch filters do not apply. All amounts are in paisa. Divide by 100 for rupees.',
    'open' => 'Open Moodle course',
    'title' => 'Institute reports', 'admin' => 'Staff dashboard', 'admissions' => 'Admissions by stage', 'enrollments' => 'Enrollments',
    'progress' => 'Learning progress', 'attendance' => 'Attendance', 'batch' => 'Batch', 'course' => 'Course', 'branch' => 'Branch', 'from' => 'From', 'to' => 'Through',
    'type' => 'Report', 'all' => 'All', 'show' => 'Show report', 'number' => 'Student number', 'name' => 'Student', 'date' => 'Enrolled on', 'status' => 'Status',
    'instructor' => 'Instructor', 'attended' => 'Attended', 'counted' => 'Counted', 'percent' => 'Attendance', 'captured' => 'Snapshot date',
    'completion' => 'Completion', 'last_access' => 'Last course visit', 'stage' => 'Current stage', 'count' => 'Applications', 'total' => 'Total',
    'download' => 'Download :format', 'empty' => 'No enrollments match these filters.', 'expiry' => 'Links expire in ten minutes. Refresh to renew.',
    'help_admissions' => 'Current stage of each application created during these dates. Each application counts once. Batch selection does not apply.',
    'help_enrollments' => 'Students enrolled during these dates, including withdrawals and cancellations.',
    'help_attendance' => 'Held classes during these dates. Late arrivals count as attended. Excused classes are excluded. A dash means no counted classes.',
    'help_progress' => 'Latest Moodle snapshot during these dates. A dash means no data was reported. Times follow the branch time zone.',
];
