<?php

declare(strict_types=1);

namespace App\Modules\Finance\Notifications;

use App\Modules\Finance\Models\Receipt;
use App\Modules\Platform\Models\File;
use App\Modules\Students\Models\Student;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Storage;

class ReceiptIssuedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Receipt $receipt,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $notifiable instanceof Student
            ? trim($notifiable->first_name.' '.$notifiable->last_name)
            : '';

        $mail = (new MailMessage)
            ->subject('Receipt #'.$this->receipt->number)
            ->greeting('Dear '.($name !== '' ? $name : 'there'))
            ->line('Your payment has been received. Please find your receipt attached.')
            ->line('Receipt number: '.$this->receipt->number);

        $file = $this->receipt->pdfFile;

        if ($file instanceof File && $file->disk !== '' && $file->key !== '') {
            $mail->attach(Storage::disk($file->disk)->path($file->key), [
                'as' => $this->receipt->number.'.pdf',
                'mime' => 'application/pdf',
            ]);
        }

        return $mail;
    }
}
