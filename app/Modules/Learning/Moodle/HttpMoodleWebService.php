<?php

declare(strict_types=1);

namespace App\Modules\Learning\Moodle;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Moodle's REST web service, configured by MOODLE_BASE_URL and MOODLE_TOKEN
 * (ADR-007). The token is server-side only and never reaches the browser.
 *
 * Every failure throws: a row that could not be delivered must go back through
 * `recordFailure` so it retries and eventually shows up on Integration Issues,
 * never be marked `succeeded` for work nobody performed.
 */
final class HttpMoodleWebService implements MoodleWebService
{
    /**
     * Moodle reports application errors as HTTP 200 with an `exception` body
     * (docs §3.4), so the payload is inspected, not just the status code.
     */
    public function call(string $function, array $params = []): array
    {
        $baseUrl = trim((string) config('moodle.base_url'));
        $token = (string) config('moodle.token');

        if ($baseUrl === '' || $token === '') {
            throw new RuntimeException(
                "Moodle is not configured (MOODLE_BASE_URL/MOODLE_TOKEN), so [{$function}] was not called.",
            );
        }

        try {
            $response = Http::asForm()->withoutRedirecting()->connectTimeout(10)
                ->timeout((int) config('moodle.timeout', 30))
                ->post(rtrim($baseUrl, '/').'/webservice/rest/server.php', array_merge([
                    'wstoken' => $token,
                    'wsfunction' => $function,
                    'moodlewsrestformat' => 'json',
                ], $params));
        } catch (ConnectionException $e) {
            throw new RuntimeException(
                "Moodle [{$function}] could not be reached: {$e->getMessage()}",
                previous: $e,
            );
        }

        if (! $response->successful()) {
            throw new RuntimeException(
                "Moodle [{$function}] failed with HTTP {$response->status()}.",
            );
        }

        if (trim($response->body()) === 'null' && in_array($function, ['enrol_manual_enrol_users', 'enrol_manual_unenrol_users'], true)) {
            return [];
        }
        $payload = $response->json();

        if (! is_array($payload)) {
            throw new RuntimeException(
                "Moodle [{$function}] returned a body that is not a JSON object.",
            );
        }

        if (isset($payload['exception']) || isset($payload['errorcode'])) {
            $reason = (string) ($payload['message'] ?? $payload['errorcode'] ?? 'unknown error');

            throw new RuntimeException("Moodle [{$function}] returned an error: {$reason}");
        }

        /** @var array<string, mixed> $payload */
        return $payload;
    }
}
