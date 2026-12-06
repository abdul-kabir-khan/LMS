<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Attendance Absence Notifications
    |--------------------------------------------------------------------------
    */

    'attendance_absence_title' => 'Attendance Alert: {{ studentName }} was marked absent',
    'attendance_absence_body' => '{{ studentName }} was marked absent on {{ date }} for the session on "{{ sessionTopic }}".',

    /*
    |--------------------------------------------------------------------------
    | Fee Reminder Notifications
    |--------------------------------------------------------------------------
    */

    'fee_reminder_title' => 'Fee Reminder: Outstanding balance of {{ amount }}',
    'fee_reminder_body' => 'An outstanding fee amount of {{ amount }} is due by {{ dueDate }} for {{ studentName }}.',

    /*
    |--------------------------------------------------------------------------
    | Document Expiry Notifications
    |--------------------------------------------------------------------------
    */

    'document_expiry_title' => 'Document Expiry Alert: {{ type }}',
    'document_expiry_body' => 'The {{ type }} document for {{ studentName }} is expiring on {{ expiryDate }}. Please renew it soon.',

];
