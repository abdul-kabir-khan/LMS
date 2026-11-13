<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Launch defaults
    |--------------------------------------------------------------------------
    |
    | Used by seeders only. Runtime behaviour reads the branch record, so a
    | second branch never inherits these silently.
    |
    */
    'default_branch_code' => env('INSTITUTE_BRANCH_CODE', 'MAIN'),
    'default_branch_name' => env('INSTITUTE_BRANCH_NAME', 'Main Campus'),

    /*
    |--------------------------------------------------------------------------
    | First super administrator
    |--------------------------------------------------------------------------
    |
    | Never hardcode these. In production the password must be supplied through
    | the environment; locally the seeder generates one and prints it once.
    |
    */
    'super_admin' => [
        'email' => env('SUPER_ADMIN_EMAIL', 'admin@example.test'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Academic defaults
    |--------------------------------------------------------------------------
    */
    'attendance_threshold_percent' => (int) env('INSTITUTE_ATTENDANCE_THRESHOLD', 75),

    'fee_grace_days' => (int) env('INSTITUTE_FEE_GRACE_DAYS', 0),

    /*
    |--------------------------------------------------------------------------
    | Student numbering
    |--------------------------------------------------------------------------
    |
    | Rendered as INS-{year}-{sequence}. The sequence is per branch per year and
    | allocated inside a transaction (Phase 2).
    |
    */
    'student_number_prefix' => env('INSTITUTE_STUDENT_PREFIX', 'INS'),
    'student_number_padding' => 5,

    /*
    |--------------------------------------------------------------------------
    | Student documents
    |--------------------------------------------------------------------------
    |
    | Documents are private objects: no public URL ever points at them, so a
    | download goes through a signed link that expires. The disk is separate from
    | the default disk so documents can be moved to their own bucket without
    | touching the rest of the application.
    |
    */
    'documents_disk' => env('INSTITUTE_DOCUMENTS_DISK', 'local'),
    'document_link_minutes' => (int) env('INSTITUTE_DOCUMENT_LINK_MINUTES', 10),

    /*
    |--------------------------------------------------------------------------
    | Locales
    |--------------------------------------------------------------------------
    |
    | Only English is active at launch (ADR-015). RTL locales are declared now
    | so the UI must never assume LTR.
    |
    */
    'supported_locales' => [
        'en' => ['label' => 'English', 'dir' => 'ltr'],
        'ur' => ['label' => 'اردو', 'dir' => 'rtl'],
        'ps' => ['label' => 'پښتو', 'dir' => 'rtl'],
    ],
];
