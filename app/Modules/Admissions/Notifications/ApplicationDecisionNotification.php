<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Notifications;

use App\Modules\Admissions\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

class ApplicationDecisionNotification extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Application $application) {}

    /** @return array<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $decision = $this->application->decision;

        $mail = new MailMessage;
        $mail->subject(__('mail.application.decision_subject', [
            'course' => $this->application->course->name,
        ]));

        $mail->line(__('mail.application.decision_body', [
            'course' => $this->application->course->name,
            'status' => $this->application->status->getLabel(),
        ]));

        if ($decision !== null) {
            $mail->line(__('mail.application.decision_reason', [
                'reason' => $decision->reason_code->getLabel(),
            ]));

            if ($decision->notes !== null) {
                $mail->line($decision->notes);
            }
        }

        $mail->action(__('mail.offer_action'), route('applicant.status'));
        $mail->salutation(__('mail.salutation'));

        return $mail;
    }
}
