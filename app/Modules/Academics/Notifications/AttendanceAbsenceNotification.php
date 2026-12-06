<?php

declare(strict_types=1);

namespace App\Modules\Academics\Notifications;

use App\Modules\Students\Models\Student;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to a guardian when a student is marked absent.
 */
class AttendanceAbsenceNotification extends Notification
{
    public function __construct(
        public readonly Student $student,
        public readonly string $date,
        public readonly string $sessionTopic,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(Student $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.absence.subject', ['student' => $this->student->fullName()]))
            ->greeting(__('mail.absence.greeting'))
            ->line(__('mail.absence.body', [
                'studentName' => $this->student->fullName(),
                'date' => $this->date,
                'sessionTopic' => $this->sessionTopic,
            ]))
            ->action(__('mail.absence.view_details'), url('/student'))
            ->line(__('mail.absence.ensure_attendance'));
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'attendance_absence',
            'student_id' => $this->student->id,
            'title' => __('notifications.attendance_absence_title', ['student' => $this->student->fullName()]),
            'message' => __('notifications.attendance_absence_body', [
                'studentName' => $this->student->fullName(),
                'date' => $this->date,
            ]),
        ];
    }
}
