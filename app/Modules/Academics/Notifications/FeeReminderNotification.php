<?php

declare(strict_types=1);

namespace App\Modules\Academics\Notifications;

use App\Modules\Students\Models\Student;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to a guardian when fees are overdue.
 */
class FeeReminderNotification extends Notification
{
    public function __construct(
        public readonly Student $student,
        public readonly float $outstandingAmount,
        public readonly string $dueDate,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(Student $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.reminder.subject', ['amount' => $this->outstandingAmount]))
            ->greeting(__('mail.reminder.greeting', ['name' => $notifiable->fullName()]))
            ->line(__('mail.reminder.body', [
                'studentName' => $this->student->fullName(),
                'amount' => $this->outstandingAmount,
                'dueDate' => $this->dueDate,
            ]))
            ->action(__('mail.reminder.pay_now'), url('/student'))
            ->line(__('mail.reminder.contact_office'));
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'fee_reminder',
            'student_id' => $this->student->id,
            'title' => __('notifications.fee_reminder_title', ['amount' => $this->outstandingAmount]),
            'message' => __('notifications.fee_reminder_body', [
                'studentName' => $this->student->fullName(),
                'amount' => $this->outstandingAmount,
                'dueDate' => $this->dueDate,
            ]),
        ];
    }
}
