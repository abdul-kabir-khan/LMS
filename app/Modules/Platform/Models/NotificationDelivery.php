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
 */
final class NotificationDelivery extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'kind',
        'user_id',
        'branch_id',
        'batch_code',
        'read_at',
        'recipient',
        'status',
        'sent_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }
}
