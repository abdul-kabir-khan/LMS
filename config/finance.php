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
