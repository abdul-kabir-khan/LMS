<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $kind
 * @property string $status
 * @property string $recipient
 * @property Carbon|null $sent_at
 * @property string|null $failure_message
 */
final class NotificationDelivery extends Model
{
    protected $table = 'notification_deliveries';

    protected $fillable = [
        'kind',
        'recipient',
        'status',
        'sent_at',
        'failure_message',
        'file_path',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
    ];

    public function markAsSent(): void
    {
        $this->forceFill([
            'status' => 'sent',
            'sent_at' => now(),
        ])->saveQuietly();
    }

    public function markAsFailed(string $message): void
    {
        $this->forceFill([
            'status' => 'failed',
            'failure_message' => $message,
        ])->saveQuietly();
    }
}
