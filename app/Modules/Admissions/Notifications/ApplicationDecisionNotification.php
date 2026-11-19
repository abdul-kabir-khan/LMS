<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Notifications;

use App\Modules\Admissions\Models\AdmissionDecision;
use App\Modules\Platform\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/**
 * Tells an applicant what was decided on their application, and why.
 *
 * Queued so a mail provider slowdown never fails the officer's action: the
 * decision is already committed, and the queue is monitored separately. The mail
 * carries the reason, because "not accepted" with no reason is the complaint the
 * institute actually receives.
 */
final class ApplicationDecisionNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(private readonly AdmissionDecision $decision) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $courseName = __('admissions.decision_mail.unknown_course');
        $application = $this->decision->application;

        if ($application !== null) {
            $course = $application->course;

            // A course can be soft-deleted between review and the email: the
            // applicant still gets the decision, just without its name.
            if ($course !== null) {
                $courseName = $course->name;
            }
        }

        $message = (new MailMessage)
            ->subject(__('admissions.decision_mail.subject', ['course' => $courseName]))
            ->greeting(__('admissions.decision_mail.greeting', [
                'name' => $notifiable instanceof User ? $notifiable->name : '',
            ]))
            ->line(__('admissions.decision_mail.outcome', [
                'course' => $courseName,
                'outcome' => $this->decision->decision->getLabel(),
            ]))
            ->line(__('admissions.decision_mail.reason', [
                'reason' => $this->decision->reason_code->getLabel(),
            ]));

        if (is_string($this->decision->notes) && $this->decision->notes !== '') {
            $message->line(__('admissions.decision_mail.notes', ['notes' => $this->decision->notes]));
        }

        return $message
            ->action(__('admissions.decision_mail.action'), route('applicant.status'))
            ->salutation(__('admissions.decision_mail.salutation'));
    }
}
