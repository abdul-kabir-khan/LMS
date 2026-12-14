<?php

declare(strict_types=1);

return [

    /*--------------------------------------------------------------------------
    | Moodle connection (ADR-007)
    |--------------------------------------------------------------------------*/

    'portal_url' => env('MOODLE_PORTAL_URL'),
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

    /* The Moodle role id an enrolment push sends (API_AND_INTEGRATION.md §3.4),
     * keyed by the `role` the outbox payload names: `ProcessOutboxJob` reads
     * `config("moodle.roles{$role}")`. The keys used to be `0` and `1`, so
     * every push looked up `roles.student`, found null and threw, and only the
     * tests that injected that same key passed.

     * Cast here: the handler requires an int, and `env()` returns a string.
     * Unset or empty is 0, which the handler refuses rather than enrolling
     * with roleid 0.
     */
    'roles' => [
        'teacher' => (int) env('MOODLE_ROLE_TEACHER', 0),
        'student' => (int) env('MOODLE_ROLE_STUDENT', 0),
    ],

    /*--------------------------------------------------------------------------
    | OIDC Single Sign-On Configuration (ADR-007, §3.5)
    |--------------------------------------------------------------------------*/

    // OIDC provider configuration for single sign-on.
    // These values must match the Moodle site's OIDC settings.
    'oidc' => [

        // The issuer URL that Moodle uses for OIDC authorization.
        // This is the base URL of the Moodle OIDC provider.
        // Falls back to global .env MOODLE_OIDC_ISSUER if not branch-specific.
        'issuer' => null,

        // The client ID registered with the Moodle OIDC provider.
        // Falls back to global .env MOODLE_OIDC_CLIENT_ID if not branch-specific.
        'client_id' => null,

        // The client secret registered with the Moodle OIDC provider.
        // Falls back to global .env MOODLE_OIDC_CLIENT_SECRET if not branch-specific.
        'client_secret' => null,

        // The redirect URI that Moodle should call after authentication.
        // This must match the redirect configured in the Moodle OIDC settings.
        // Falls back to global .env MOODLE_OIDC_REDIRECT_URI if not branch-specific.
        'redirect_uri' => null,

        // The scope to request from the OIDC provider.
        // 'openid' enables identity layer, 'profile' adds basic profile info.
        // Falls back to global .env MOODLE_OIDC_SCOPE if not branch-specific.
        'scope' => null,

        // Number of seconds the ID token is valid.
        // After this time, the user must re-authenticate.
        // Falls back to global .env MOODLE_OIDC_TOKEN_EXPIRY if not branch-specific.
        'token_expiry' => null,
    ],

];
