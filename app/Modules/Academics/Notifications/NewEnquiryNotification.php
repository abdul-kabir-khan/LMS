<?php

declare(strict_types=1);

namespace App\Modules\Academics\Notifications;

use App\Modules\Platform\Models\Enquiry;
use App\Modules\Platform\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewEnquiryNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public Enquiry $enquiry) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(__('public.contact.notification'))
            ->replyTo($this->enquiry->email)
            ->line(__('public.contact.sender', ['name' => $this->enquiry->name, 'email' => $this->enquiry->email]))
            ->line(__('public.contact.topic', ['subject' => $this->enquiry->subject]));

        if ($this->enquiry->phone) {
            $message->line(__('public.contact.callback', ['phone' => $this->enquiry->phone]));
        }

        return $message->line($this->enquiry->message);
    }
}
