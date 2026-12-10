<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Enums\EnquiryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An enquiry submitted via the public contact form (FR-WEB-05).
 * Each enquiry is branch-scoped; super-admins see all.
 *
 * @property int $id
 * @property int $branch_id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string $subject
 * @property string $message
 * @property string $status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Enquiry extends Model
{
    protected $table = 'enquiries';

    /** @var list<string> */
    protected $fillable = [
        'branch_id',
        'name',
        'email',
        'phone',
        'subject',
        'message',
        'status',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'status' => EnquiryStatus::class,
    ];

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<EnquiryReply, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(EnquiryReply::class);
    }
}
