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
    'currency' => env('INSTITUTE_CURRENCY', 'PKR'),

    'attendance_threshold_percent' => (int) env('INSTITUTE_ATTENDANCE_THRESHOLD', 75),

    'fee_grace_days' => (int) env('INSTITUTE_FEE_GRACE_DAYS', 0),

    /*
    |--------------------------------------------------------------------------
    | Offer expiry
    |--------------------------------------------------------------------------
    |
    | FR-ADM-06 sets the default at seven days. The deadline is copied onto each
    | offer when it is issued, so changing this never shortens an offer an
    | applicant already holds.
    |
    */
    'offer_expiry_days' => (int) env('INSTITUTE_OFFER_EXPIRY_DAYS', 7),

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
    | Staff two-factor authentication
    |--------------------------------------------------------------------------
    |
    | SECURITY.md requires TOTP for every staff role, so it defaults to on
    | everywhere except a `local` environment. Local development may set
    | INSTITUTE_REQUIRE_MFA=false to sign in without an authenticator app; this
    | must never be disabled in staging or production.
    |
    */
    // Config files load before the container can resolve `app()`, so the
    // environment is read from APP_ENV directly rather than via app()->environment().
    'require_mfa' => (bool) env('INSTITUTE_REQUIRE_MFA', env('APP_ENV', 'production') !== 'local'),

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
