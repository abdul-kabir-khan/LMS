<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only audit trail (SECURITY.md §7).
 *
 * Records are never updated or deleted; attempts throw rather than silently
 * corrupting the trail.
 *
 * @property int $id
 * @property int|null $actor_id
 * @property string $action
 * @property string $entity_type
 * @property string|null $entity_id
 * @property int|null $branch_id
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'plt_audit_logs';

    /** @var list<string> */
    protected $fillable = [
        'actor_id',
        'actor_ip',
        'user_agent',
        'action',
        'entity_type',
        'entity_id',
        'branch_id',
        'before',
        'after',
        'request_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Audit logs are append-only and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new LogicException('Audit logs are append-only and cannot be deleted.');
        });
    }

    /** @param Builder<self> $query */
    public function scopeForEntity(Builder $query, Model $entity): void
    {
        $query->where('entity_type', $entity::class)
            ->where('entity_id', (string) $entity->getKey());
    }
}
