<?php

declare(strict_types=1);

namespace App\Modules\Academics\Notifications;

use App\Modules\Academics\Models\Document;
use App\Modules\Students\Models\Student;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent when a student's document is expiring soon.
 */
class DocumentExpiryNotification extends Notification
{
    public function __construct(
        public readonly Student $student,
        public readonly string $documentType,
        public readonly string $expiryDate,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(Student $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.expiry.subject', ['type' => $this->documentType]))
            ->greeting(__('mail.expiry.greeting', ['name' => $notifiable->fullName()]))
            ->line(__('mail.expiry.body', [
                'studentName' => $this->student->fullName(),
                'documentType' => $this->documentType,
                'expiryDate' => $this->expiryDate,
            ]))
            ->action(__('mail.expiry.view_documents'), url('/student'))
            ->line(__('mail.expiry.renew_soon'));
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'document_expiry',
            'student_id' => $this->student->id,
            'title' => __('notifications.document_expiry_title', ['type' => $this->documentType]),
            'message' => __('notifications.document_expiry_body', [
                'studentName' => $this->student->fullName(),
                'documentType' => $this->documentType,
                'expiryDate' => $this->expiryDate,
            ]),
        ];
    }
}
