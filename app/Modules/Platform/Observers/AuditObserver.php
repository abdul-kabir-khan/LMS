<?php

declare(strict_types=1);

namespace App\Modules\Platform\Observers;

use App\Modules\Platform\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * Turns model events into audit entries with a before/after diff.
 */
final class AuditObserver
{
    public function __construct(private readonly AuditLogger $logger) {}

    public function created(Model $model): void
    {
        $this->logger->log(
            $this->action('created', $model),
            $model,
            [],
            $this->clean($model->getAttributes()),
        );
    }

    public function updated(Model $model): void
    {
        $changes = $this->clean($model->getChanges());
        unset($changes['updated_at']);

        if ($changes === []) {
            return;
        }

        $before = $this->clean(array_intersect_key($model->getOriginal(), $changes));

        $this->logger->log($this->action('updated', $model), $model, $before, $changes);
    }

    public function deleted(Model $model): void
    {
        $this->logger->log(
            $this->action('deleted', $model),
            $model,
            $this->clean($model->getOriginal()),
        );
    }

    private function action(string $event, Model $model): string
    {
        return $model->getMorphClass().'.'.$event;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function clean(array $attributes): array
    {
        return $this->logger->redact($attributes);
    }
}
