<?php

declare(strict_types=1);

namespace App\Modules\Academics\Services;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Notifications\AcademicNotice;
use App\Modules\Platform\Models\NotificationDelivery;
use App\Modules\Platform\Models\User;

final class AcademicNotices
{
    /** @param array<int, int|null> $userIds */
    public function send(Batch $batch, string $event, array $userIds): void
    {
        $ids = array_filter($userIds);
        if (! $ids) {
            return;
        }
        $accounts = User::query()->where('branch_id', $batch->branch_id)->whereNotNull('email_verified_at')
            ->whereIn('id', $ids)->get();
        foreach ($accounts as $account) {
            if ($account->isActive()) {
                $delivery = NotificationDelivery::query()->create([
                    'kind' => 'academic_'.$event, 'recipient' => 'user:'.$account->id,
                    'user_id' => $account->id, 'branch_id' => $batch->branch_id, 'batch_code' => $batch->code,
                ]);
                $account->notify(new AcademicNotice($event, $batch->code, $delivery->id));
            }
        }
    }
}
