<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Models;

use App\Modules\Admissions\Enums\ApplicationDocumentType;
use App\Modules\Platform\Models\File;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A document attached to an application: a typed link to a stored file plus who
 * verified it, if anyone has (DATA_MODEL.md §3.2).
 *
 * The bytes live in the shared `files` table and on a private disk; nothing here
 * is publicly reachable.
 *
 * @property int $id
 * @property int $application_id
 * @property int $file_id
 * @property ApplicationDocumentType $document_type
 * @property Carbon|null $verified_at
 * @property int|null $verified_by
 * @property File|null $file
 */
class ApplicationDocument extends Model
{
    protected $table = 'application_documents';

    /** @var list<string> */
    protected $fillable = [
        'application_id',
        'file_id',
        'document_type',
        'verified_at',
        'verified_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'document_type' => ApplicationDocumentType::class,
            'verified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<File, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }
}
