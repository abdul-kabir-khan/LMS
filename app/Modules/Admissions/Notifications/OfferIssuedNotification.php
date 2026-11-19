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

/**
 * Tells an applicant they have been offered a seat, in which batch, and by when
 * they must answer (FR-ADM-06).
 *
 * The deadline is in the email because it is the whole point of an offer: an
 * applicant who only learns about it when it expires has been failed by the mail.
 */
final class OfferIssuedNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(private readonly Offer $offer) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $courseName = __('admissions.decision_mail.unknown_course');
        $batchName = __('admissions.offer.batch_unknown');
        $application = $this->offer->application;

        if ($application !== null) {
            $course = $application->course;

            if ($course !== null) {
                $courseName = $course->name;
            }
        }

        // A batch can be soft-deleted between the offer and the email; the
        // applicant still gets the offer they were given.
        if ($this->offer->batch !== null) {
            $batchName = $this->offer->batch->code;
        }

        return (new MailMessage)
            ->subject(__('admissions.offer_mail.subject', ['course' => $courseName]))
            ->greeting(__('admissions.offer_mail.greeting', [
                'name' => $notifiable instanceof User ? $notifiable->name : '',
            ]))
            ->line(__('admissions.offer_mail.issued', ['course' => $courseName]))
            ->line(__('admissions.offer_mail.batch', ['batch' => $batchName]))
            ->line(__('admissions.offer_mail.deadline', [
                'date' => $this->offer->expires_at->toFormattedDateString(),
            ]))
            ->action(__('admissions.offer_mail.action'), route('applicant.status'))
            ->salutation(__('admissions.offer_mail.salutation'));
    }
}
