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

    // The Moodle auth plugin a created account uses: OIDC only, and no password
    // is ever sent (API_AND_INTEGRATION.md §3.3).
    'auth' => env('MOODLE_AUTH', 'oidc'),

    // Health probe only: short so /health never hangs a deploy gate.
    'health_timeout' => (int) env('MOODLE_HEALTH_TIMEOUT', 3),

    /*
     * The Moodle role id an enrolment push sends (API_AND_INTEGRATION.md §3.4),
     * keyed by the `role` the outbox payload names: `ProcessOutboxJob` reads
     * `config("moodle.roles.{$role}")`. The keys used to be `0` and `1`, so
     * every push looked up `roles.student`, found null and threw, and only the
     * tests that injected that same key passed.
     *
     * Cast here: the handler requires an int, and `env()` returns a string.
     * Unset or empty is 0, which the handler refuses rather than enrolling
     * with roleid 0.
     */
    'roles' => [
        'teacher' => (int) env('MOODLE_ROLE_TEACHER', 0),
        'student' => (int) env('MOODLE_ROLE_STUDENT', 0),
    ],
];
