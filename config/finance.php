<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Payment gateway
    |--------------------------------------------------------------------------
    |
    | ADR-013 puts every provider behind one adapter contract. Only the fake
    | adapter ships today, so tests and local development can exercise signed
    | callbacks without a merchant account; a live provider lands with its own
    | credentials and is selected here, never in application code.
    |
    | The fake adapter trusts nothing without a secret: an empty secret makes
    | every signature check fail rather than accept unverified money.
    |
    */
    'gateway' => [
        'driver' => env('PAYMENT_GATEWAY_DRIVER', 'fake'),

        'fake' => [
            'secret' => env('PAYMENT_GATEWAY_SECRET', ''),
        ],

        /*
        | The live provider (ADR-019). `webhook_secret` is the shared secret from
        | the Safepay dashboard's Endpoints page; without it every callback is
        | refused. The sandbox flag and API keys are for checkout initiation, which
        | lands once sandbox credentials exist.
        */
        'safepay' => [
            'sandbox' => (bool) env('PAYMENT_GATEWAY_SAFEPAY_SANDBOX', true),
            'public_key' => env('PAYMENT_GATEWAY_SAFEPAY_PUBLIC_KEY', ''),
            'secret_key' => env('PAYMENT_GATEWAY_SAFEPAY_SECRET_KEY', ''),
            'webhook_secret' => env('PAYMENT_GATEWAY_SAFEPAY_WEBHOOK_SECRET', ''),

            // A captured callback is refused once its timestamp is older than this,
            // so a replay cannot be credited a second time (ADR-019).
            'tolerance_seconds' => (int) env('PAYMENT_GATEWAY_SAFEPAY_TOLERANCE', 300),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Inbound webhooks
    |--------------------------------------------------------------------------
    |
    | API_AND_INTEGRATION.md §6 caps an inbound callback body at 64 KB before any
    | parsing happens.
    |
    */
    'webhook_max_bytes' => 65536,

    /*
    |--------------------------------------------------------------------------
    | Receipt download links
    |--------------------------------------------------------------------------
    |
    | A receipt is a private document, so staff download it through a signed link
    | that expires; the link is the authorisation, as it is for student documents.
    |
    */
    'receipt_link_minutes' => (int) env('INSTITUTE_RECEIPT_LINK_MINUTES', 10),
];
