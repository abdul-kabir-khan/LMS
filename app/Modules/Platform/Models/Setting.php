<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models;

use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stored setting. Not branch-scoped by a global scope: the service reads the
 * branch row and the institute default deliberately, side by side.
 *
 * @property int $id
 * @property string $key
 * @property mixed $value
 * @property int|null $branch_id
 * @property int|null $updated_by
 */
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasFactory;

    protected $table = 'settings';

    /** @var list<string> */
    protected $fillable = [
        'key',
        'value',
        'branch_id',
        'updated_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function newFactory(): SettingFactory
    {
        return SettingFactory::new();
    }
}
