<?php

declare(strict_types=1);

namespace App\Modules\Academics\Notifications;

use App\Modules\Platform\Models\Enquiry;
use App\Modules\Platform\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Fired when a new enquiry is submitted via the public contact form.
 * Sent to branch admins and recorded in the outbox for admin UI.
 */
class NewEnquiryNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Enquiry $enquiry) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return $notifiable->hasRole('super-admin')
            ? ['database']
            : ['database', 'mail'];
    }

    public function toMail(User $notifiable): ?MailMessage
    {
        return (new MailMessage)
            ->subject('New enquiry: '.$this->enquiry->subject)
            ->line('Name: '.$this->enquiry->name)
            ->line('Email: '.$this->enquiry->email)
            ->line('Phone: '.($this->enquiry->phone ?? '—'))
            ->line('Subject: '.$this->enquiry->subject)
            ->line('Message: '.$this->enquiry->message)
            ->action('View Enquiry', route('platform.enquiries.show', $this->enquiry))
            ->line('Reply from the admin panel to respond.');
    }

    /** @return array<string, mixed> */
    public function toArray(User $notifiable): array
    {
        return [
            'enquiry_id' => $this->enquiry->id,
            'name' => $this->enquiry->name,
            'email' => $this->enquiry->email,
            'subject' => $this->enquiry->subject,
            'status' => $this->enquiry->status,
            'created_at' => $this->enquiry->created_at,
        ];
    }
}
