<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Support\Money;
use Database\Factories\Modules\Finance\Models\InvoiceLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
    /** @use HasFactory<InvoiceLineFactory> */
    use HasFactory;

    protected $table = 'invoice_lines';

    /** @var list<string> */
    protected $fillable = [
        'invoice_id',
        'description',
        'quantity',
        'unit_paisa',
        'total_paisa',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_paisa' => 'integer',
            'total_paisa' => 'integer',
        ];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function total(): Money
    {
        return Money::fromPaisa($this->total_paisa);
    }

    public function unit(): Money
    {
        return Money::fromPaisa($this->unit_paisa);
    }

    public static function newFactory(): InvoiceLineFactory
    {
        return InvoiceLineFactory::new();
    }
}
