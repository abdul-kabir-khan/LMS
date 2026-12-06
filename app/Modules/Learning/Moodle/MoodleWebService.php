<?php

declare(strict_types=1);

namespace App\Modules\Learning\Moodle;

/**
 * The only way application code talks to Moodle (ADR-007).
 *
 * Calls are limited to the allowlisted functions in
 * docs/API_AND_INTEGRATION.md §3.2; adding one is a documentation change and a
 * review, not a code detail. Nothing here is called in-request: domain writes
 * leave an outbox row and a worker drains it (ADR-008).
 */
interface MoodleWebService
{
    /**
     * Call one allowlisted function and return its decoded result.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     *
     * @throws \RuntimeException when the call cannot be made, the transport fails, or Moodle answers with an error payload
     */
    public function call(string $function, array $params = []): array;
}
