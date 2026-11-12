<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Support\BranchContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes audit entries for privileged and financial actions.
 *
 * A failed audit write must never take down the user's request, but it must be
 * loud in the logs so it can be alerted on.
 */
final class AuditLogger
{
    /** Attributes that must never reach the audit trail. */
    private const REDACTED = [
        'password',
        'remember_token',
        'mfa_secret',
        'mfa_recovery_codes',
        'token',
        'secret',
        'api_key',
    ];

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function log(
        string $action,
        ?Model $entity = null,
        array $before = [],
        array $after = [],
        ?int $branchId = null,
    ): void {
        try {
            $actor = Auth::user();

            AuditLog::create([
                'actor_id' => $actor?->getAuthIdentifier(),
                'actor_ip' => $this->requestIp(),
                'user_agent' => $this->userAgent(),
                'action' => $action,
                'entity_type' => $entity !== null ? $entity::class : 'system',
                'entity_id' => $entity !== null ? (string) $entity->getKey() : null,
                'branch_id' => $branchId
                    ?? $entity?->getAttribute('branch_id')
                    // A branch record is its own scope: attribute the entry to it.
                    ?? ($entity instanceof Branch ? $entity->getKey() : null)
                    ?? $actor?->getAttribute('branch_id')
                    ?? app(BranchContext::class)->id(),
                'before' => $before === [] ? null : $this->redact($before),
                'after' => $after === [] ? null : $this->redact($after),
                'request_id' => $this->requestId(),
            ]);
        } catch (Throwable $e) {
            Log::error('audit.write_failed', [
                'action' => $action,
                'entity' => $entity?->getMorphClass(),
                'entity_id' => $entity?->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function redact(array $attributes): array
    {
        foreach (self::REDACTED as $key) {
            if (array_key_exists($key, $attributes)) {
                $attributes[$key] = '[redacted]';
            }
        }

        return $attributes;
    }

    private function requestIp(): ?string
    {
        return app()->runningInConsole() ? null : request()->ip();
    }

    private function userAgent(): ?string
    {
        if (app()->runningInConsole()) {
            return null;
        }

        return Str::limit((string) request()->userAgent(), 250, '');
    }

    private function requestId(): ?string
    {
        if (app()->runningInConsole()) {
            return null;
        }

        $id = request()->header('X-Request-Id');

        return is_string($id) ? Str::limit($id, 64, '') : null;
    }
}
