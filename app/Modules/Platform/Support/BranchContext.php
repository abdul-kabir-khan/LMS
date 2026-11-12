<?php

declare(strict_types=1);

namespace App\Modules\Platform\Support;

/**
 * Holds the branch a request is scoped to (ADR-010).
 *
 * `null` means "no branch restriction" and is only ever set for super
 * administrators or console contexts. Everything else must be scoped.
 */
final class BranchContext
{
    private ?int $branchId = null;

    private bool $explicitlyUnscoped = false;

    public function set(?int $branchId): void
    {
        $this->branchId = $branchId;
        $this->explicitlyUnscoped = $branchId === null;
    }

    public function id(): ?int
    {
        return $this->branchId;
    }

    public function has(): bool
    {
        return $this->branchId !== null;
    }

    public function isUnscoped(): bool
    {
        return $this->explicitlyUnscoped;
    }

    public function clear(): void
    {
        $this->branchId = null;
        $this->explicitlyUnscoped = false;
    }

    /**
     * Run a callback with scoping suspended, restoring the previous context.
     *
     * Any call site must carry a `// @allow-cross-branch: <reason>` annotation
     * (AI_DEVELOPMENT_RULES §14) and be reviewed.
     */
    public function runWithoutScope(callable $callback): mixed
    {
        $previous = $this->branchId;
        $this->branchId = null;

        try {
            return $callback();
        } finally {
            $this->branchId = $previous;
        }
    }
}
