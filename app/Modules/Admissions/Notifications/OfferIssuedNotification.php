<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Notifications;

use App\Modules\Admissions\Models\Offer;
use App\Modules\Platform\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

class OfferIssuedNotification extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Offer $offer) {}

    /** @return array<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $course = $this->offer->application?->course->name ?? __('mail.offer_course_unknown');

        $mail = new MailMessage;
        $mail->subject(__('mail.offer_subject', ['course' => $course]));
        $mail->greeting(__('mail.greeting', ['name' => $notifiable instanceof User ? $notifiable->name : '']));
        $mail->line(__('mail.offer_body', [
            'course' => optional($this->offer->application?->course)->name,
            'batch' => $this->offer->batch?->code,
        ]));
        $mail->action(__('mail.offer_action'), route('applicant.status'));
        $mail->salutation(__('mail.salutation'));

        return $mail;
    }
}
