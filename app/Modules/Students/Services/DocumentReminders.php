<?php

declare(strict_types=1);

namespace App\Modules\Students\Services;

use App\Modules\Academics\Notifications\AcademicNotice;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\NotificationDelivery;
use App\Modules\Platform\Models\User;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\StudentDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class DocumentReminders
{
    /** @return Builder<StudentDocument> */
    public function due(Branch $branch): Builder
    {
        $today = today($branch->timezone);

        return StudentDocument::query()->where('expires_at', '>=', $today->toDateString())
            ->where('expires_at', '<', $today->copy()->addDays(31)->toDateString())
            ->whereHas('student', fn ($q) => $q->where('branch_id', $branch->id)->where('status', StudentStatus::Active));
    }

    public function run(bool $preview = false): int
    {
        $total = 0;
        foreach (Branch::query()->where('is_active', true)->get() as $branch) {
            foreach ($this->due($branch)->select('id')->lazyById(100) as $document) {
                $total += DB::transaction(function () use ($document, $branch, $preview): int {
                    $current = $this->due($branch)->with('student')->lockForUpdate()->find($document->id);
                    if (! $current?->student?->user_id || ! $current->expires_at) {
                        return 0;
                    }
                    $account = User::query()->where('branch_id', $branch->id)->whereNotNull('email_verified_at')
                        ->find($current->student->user_id);
                    if (! $account?->isActive()) {
                        return 0;
                    }
                    $key = [
                        'kind' => 'document_expiry:'.$current->id.':'.$current->expires_at->toDateString(),
                        'user_id' => $account->id, 'branch_id' => $branch->id,
                    ];
                    if (NotificationDelivery::query()->where($key)->exists()) {
                        return 0;
                    }
                    if (! $preview) {
                        $delivery = NotificationDelivery::query()->create($key + ['recipient' => 'user:'.$account->id]);
                        $account->notify(new AcademicNotice('expiry', '', $delivery->id));
                    }

                    return 1;
                }, 3);
            }
        }

        return $total;
    }
}
