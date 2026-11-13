<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models;

use Database\Factories\FileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * An uploaded file's metadata. The bytes live on `disk` under `key`.
 *
 * @property int $id
 * @property string $disk
 * @property string $key
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property string $checksum
 * @property string $visibility
 * @property int|null $uploaded_by
 */
class File extends Model
{
    /** @use HasFactory<FileFactory> */
    use HasFactory;

    protected $table = 'files';

    /** @var list<string> */
    protected $fillable = [
        'disk',
        'key',
        'original_name',
        'mime',
        'size',
        'checksum',
        'visibility',
        'uploaded_by',
        'attachable_type',
        'attachable_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public static function newFactory(): FileFactory
    {
        return FileFactory::new();
    }
}
