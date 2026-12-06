<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A reply to an enquiry (FR-WEB-05).
 *
 * @property int $id
 * @property int $enquiry_id
 * @property int $branch_id
 * @property string $author_name
 * @property string $author_email
 * @property text $message
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class EnquiryReply extends Model
{
    /** @use HasFactory<EnquiryReplyFactory> */
    use HasFactory;

    protected $table = 'enquiry_replies';

    /** @var list<string> */
    protected $fillable = [
        'enquiry_id',
        'branch_id',
        'author_name',
        'author_email',
        'message',
    ];

    /** @var list<string> */
    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /** @return BelongsTo<Enquiry, $this> */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }
}
