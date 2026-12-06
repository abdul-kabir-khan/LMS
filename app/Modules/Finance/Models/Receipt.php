<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Platform\Concerns\BelongsToBranch;
use App\Modules\Platform\Models\File;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A numbered receipt for a payment (DATA_MODEL.md §3.5, FR-FIN-07).
 *
 * The number is allocated once and never reused, and one payment has at most one
 * receipt, so issuing the same receipt twice returns what already exists rather
 * than producing a second document or a second email.
 */
class Receipt extends Model
{
    use BelongsToBranch;

    protected $table = 'receipts';

    /** @var list<string> */
    protected $fillable = [
        'number',
        'payment_id',
        'branch_id',
        'pdf_file_id',
        'refund_id',
        'issued_at',
        'emailed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'issued_at' => 'date',
            'emailed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<File, $this> */
    public function pdfFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'pdf_file_id');
    }

    /** @return BelongsTo<Refund, $this> */
    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class, 'refund_id');
    }

    /** A credit receipt is issued for a refund rather than a payment. */
    public function isCredit(): bool
    {
        return $this->refund_id !== null;
    }
}
