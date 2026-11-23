<?php

declare(strict_types=1);

namespace App\Modules\Finance\Notifications;

use App\Modules\Finance\Models\Receipt;
use App\Modules\Platform\Models\File;
use App\Modules\Students\Models\Student;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Storage;

class ReceiptIssuedNotification extends Notification implements ShouldQueue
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
            $mail->attach(Storage::disk($file->disk)->path($file->key), [
                'as' => $this->receipt->number.'.pdf',
                'mime' => 'application/pdf',
            ]);
        }

        return $mail;
    }
}
