<?php

declare(strict_types=1);

namespace App\Modules\Academics\Notifications;

use App\Modules\Platform\Models\NotificationDelivery;
use App\Modules\Platform\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class AcademicNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public string $event, public string $batch, public int $deliveryId)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        $delivery = NotificationDelivery::query()->where('user_id', $notifiable->id)->find($this->deliveryId);
        if (! $delivery || $delivery->sent_at) {
            return false;
        }
        if (! $notifiable->isActive() || ! $notifiable->hasVerifiedEmail() || $delivery->branch_id !== $notifiable->branch_id) {
            $delivery->update(['status' => 'skipped']);

            return false;
        }

        return true;
    }

    public function afterSending(object $notifiable, string $channel, mixed $response): void
    {
        NotificationDelivery::query()->whereKey($this->deliveryId)->update(['status' => 'sent', 'sent_at' => now()]);
    }

    public function failed(\Throwable $exception): void
    {
        NotificationDelivery::query()->whereKey($this->deliveryId)->whereNull('sent_at')->update(['status' => 'failed']);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject(__('assessment.'.$this->event))
            ->line(__('assessment.email_'.$this->event, ['batch' => $this->batch]))
            ->action(__('assessment.open'), route('applicant.status'));
    }
}
