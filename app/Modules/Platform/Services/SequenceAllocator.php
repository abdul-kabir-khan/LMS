<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use Illuminate\Support\Facades\DB;

/**
 * Allocates identifiers that must be sequential and gapless per key, such as
 * student numbers (DATA_MODEL.md §3.1).
 *
 * The counter row is locked inside the caller's transaction, so two concurrent
 * creates cannot receive the same number. Numbers are never reused, even if the
 * allocation is rolled back — a gap is preferable to a duplicate.
 */
final class SequenceAllocator
{
    public function next(string $key, int $start = 1): int
    {
        return DB::transaction(function () use ($key, $start): int {
            $now = now();

            DB::table('plt_sequences')->insertOrIgnore([
                'key' => $key,
                'next_value' => $start,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $row = DB::table('plt_sequences')->where('key', $key)->lockForUpdate()->first();

            /** @var array<string, mixed> $values */
            $values = (array) $row;
            $value = (int) ($values['next_value'] ?? $start);

            DB::table('plt_sequences')->where('key', $key)->update([
                'next_value' => $value + 1,
                'updated_at' => $now,
            ]);

            return $value;
        });
    }
}
