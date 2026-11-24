<?php

declare(strict_types=1);

namespace App\Modules\Finance\Notifications;

use App\Modules\Finance\Models\Receipt;
use App\Modules\Platform\Models\File;
use App\Modules\Students\Models\Student;
use Illuminate\Mail\Attachment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Sent inline rather than queued: the receipt's `emailed_at` records a delivery,
 * so the call must not return before the mail transport has taken the message.
 */
class ReceiptIssuedNotification extends Notification
{
    public function __construct(
        public readonly Receipt $receipt,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(Student $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('mail.receipt.subject', ['number' => $this->receipt->number]))
            ->greeting(__('mail.receipt.greeting', ['name' => $notifiable->fullName()]))
            ->line(__('mail.receipt.body'))
            ->line(__('mail.receipt.number', ['number' => $this->receipt->number]));

        $file = $this->receipt->pdfFile;

        if ($file instanceof File) {
            // ADR-009 stores documents on S3-compatible disks, which have no
            // local path, so the PDF comes from the disk's read stream.
            $mail->attach(Attachment::fromData(
                fn () => Storage::disk($file->disk)->readStream($file->key),
                $this->receipt->number.'.pdf',
            )->withMime('application/pdf'));
        }

        return $mail;
    }
}
