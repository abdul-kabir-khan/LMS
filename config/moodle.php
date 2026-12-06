<?php

declare(strict_types=1);

return [
    /*--------------------------------------------------------------------------
    | Moodle connection (ADR-007)
    |--------------------------------------------------------------------------
    |
    | The token is a dedicated web-service token for the allowlisted functions
    | in docs/API_AND_INTEGRATION.md §3.2. It is never exposed to the browser.
    |
    */
    'base_url' => env('MOODLE_BASE_URL'),
    'token' => env('MOODLE_TOKEN'),
    'service' => env('MOODLE_SERVICE', 'ims_sync'),

    // Outbound Web Service calls.
    'timeout' => (int) env('MOODLE_TIMEOUT', 30),

    // Health probe only: short so /health never hangs a deploy gate.
    'health_timeout' => (int) env('MOODLE_HEALTH_TIMEOUT', 3),

    // Roles for enrolment sync (ADR-007 §4.2).
    // When set, enrolment pushes will validate that the target user has
    // at least one of these Moodle roles. If not set, no role validation
    // is performed (backward compatible).
    'roles' => [
        0 => env('MOODLE_ROLE_TEACHER', null),
        1 => env('MOODLE_ROLE_STUDENT', null),
    ],
];
