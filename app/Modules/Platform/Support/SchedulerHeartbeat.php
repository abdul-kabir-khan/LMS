<?php

declare(strict_types=1);

namespace App\Modules\Platform\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Proof that the scheduler's loop is not only alive but *firing*.
 *
 * A process probe only sees the `schedule:work` process, so a loop that runs
 * but whose ticks never reach the tasks looks identical from outside. The loop
 * stamps this key every minute; the app containers read it, which is why it
 * lives in the shared cache rather than in memory.
 */
final class SchedulerHeartbeat
{
    public const CACHE_KEY = 'health:scheduler-heartbeat';

    /**
     * The scheduler ticks every minute, so three missed ticks is a stalled
     * scheduler rather than a slightly late one.
     */
    public const STALE_AFTER_SECONDS = 180;

    /** No expiry: a scheduler that stopped must keep looking stopped. */
    public static function record(): void
    {
        Cache::forever(self::CACHE_KEY, now()->getTimestamp());
    }

    /** Null when nothing usable is stored, which is no evidence of a stall. */
    public static function lastRunAt(): ?int
    {
        $value = Cache::get(self::CACHE_KEY);

        // Redis returns the stored timestamp as a numeric string, while the array
        // store used in tests returns the integer it was given. Both are the same
        // heartbeat; accepting only one silently reports "never run" in production.
        return match (true) {
            is_int($value) => $value,
            is_string($value) && ctype_digit($value) => (int) $value,
            default => null,
        };
    }
}
