<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\WebhookEventStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * A stored inbound gateway callback (API_AND_INTEGRATION.md §4, ADR-013).
 *
 * The row is written before any money moves, and `(provider, gateway_txn_id)` is
 * unique, so a retried delivery is refused at the database rather than trusted to
 * the caller. `payload` keeps the raw body for reconciliation.
 */
class WebhookEvent extends Model
{
    protected $table = 'webhook_events';

    /** @var list<string> */
    protected $fillable = [
        'provider',
        'event_id',
        'gateway_txn_id',
        'payload',
        'status',
        'failure_reason',
        'received_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => WebhookEventStatus::class,
            'received_at' => 'datetime',
        ];
    }
}
