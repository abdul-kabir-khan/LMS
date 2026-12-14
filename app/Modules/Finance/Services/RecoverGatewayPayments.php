<?php

declare(strict_types=1);

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Enums\WebhookEventStatus;
use App\Modules\Finance\Gateways\PaymentGateway;
use App\Modules\Finance\Jobs\ApplyGatewayPayment;
use App\Modules\Finance\Models\WebhookEvent;
use Illuminate\Support\Facades\Log;

final class RecoverGatewayPayments
{
    private const LIMIT = 3;

    public function __construct(private PaymentGateway $gateway) {}

    /** @return array{eligible:int,queued:int,exhausted:int} */
    public function run(bool $preview): array
    {
        // Only the current adapter can interpret its own verified callbacks.
        $waiting = WebhookEvent::query()
            ->where('provider', $this->gateway->name())
            ->where('status', WebhookEventStatus::Received)
            ->whereNotNull('gateway_txn_id')
            ->where('updated_at', '<=', now()->subMinutes(10));
        $exhausted = (clone $waiting)->where('recovery_attempts', '>=', self::LIMIT)->count();
        $eligible = $waiting->where('recovery_attempts', '<', self::LIMIT);
        $ids = (clone $eligible)->oldest('updated_at')->orderBy('id')->limit(100)->pluck('id');
        $queued = 0;
        if (! $preview) {
            if ($exhausted > 0) {
                Log::warning('Payment confirmations require manual reconciliation.', ['count' => $exhausted]);
            }
            foreach ($ids as $id) {
                // Claim before dispatch. A queue outage leaves another opportunity
                // after ten minutes, even if the scheduler stops mid-batch.
                $claimed = (clone $eligible)->whereKey($id)
                    ->increment('recovery_attempts', 1, ['updated_at' => now()]);
                if ($claimed === 1) {
                    ApplyGatewayPayment::dispatch($id);
                    $queued++;
                }
            }
        }

        return ['eligible' => $ids->count(), 'queued' => $queued, 'exhausted' => $exhausted];
    }
}
