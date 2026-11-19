<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Models;

use App\Modules\Admissions\Models\Application;
use App\Modules\Academics\Models\Batch;
use App\Modules\Platform\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class Offer extends Model
{
    protected $table = 'offers';

    protected $fillable = [
        'application_id',
        'batch_id',
        'expires_at',
        'seat_held',
        'accepted_at',
        'declined_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'seat_held' => 'boolean',
        'accepted_at' => 'datetime',
        'declined_at' => 'datetime',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function accepts(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }
}
