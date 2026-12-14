<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\Support\BranchContext;
use Illuminate\Contracts\Cache\Repository;

/**
 * Institutional values that change without a deploy: currency, fee grace days,
 * numbering prefixes, attendance threshold.
 *
 * Lookup order is branch → institute default → caller default (which is the
 * shipped configuration). Both scopes are cached as whole maps, because settings
 * are read far more often than written and a per-key cache would multiply
 * round-trips. Writes flush the affected scope so a change is visible on the next
 * read rather than after a TTL.
 */
final class Settings
{
    private const CACHE_PREFIX = 'settings';

    public function __construct(
        private readonly BranchContext $context,
        private readonly Repository $cache,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        $branchValues = $this->valuesFor($this->context->id());

        if (array_key_exists($key, $branchValues)) {
            return $branchValues[$key];
        }

        $globalValues = $this->valuesFor(null);

        return array_key_exists($key, $globalValues) ? $globalValues[$key] : $default;
    }

    public function set(string $key, mixed $value, ?int $branchId = null): Setting
    {
        /** @var Setting $setting */
        $setting = Setting::query()->updateOrCreate(
            ['key' => $key, 'branch_id' => $branchId],
            ['value' => $value, 'updated_by' => auth()->id()],
        );

        $this->cache->forget($this->cacheKey($branchId));

        return $setting;
    }

    /** Forget one key by deleting its row and flushing the scope. */
    public function forget(string $key, ?int $branchId = null): void
    {
        Setting::query()
            ->where('key', $key)
            ->when(
                $branchId === null,
                fn ($query) => $query->whereNull('branch_id'),
                fn ($query) => $query->where('branch_id', $branchId),
            )
            ->delete();

        $this->cache->forget($this->cacheKey($branchId));
    }

    public function flush(?int $branchId = null): void
    {
        $this->cache->forget($this->cacheKey($branchId));
    }

    /**
     * Branch values laid over institute defaults, for display in a form.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return [...$this->valuesFor(null), ...$this->valuesFor($this->context->id())];
    }

    public function currency(): string
    {
        return (string) $this->get('currency', config('institute.currency', 'PKR'));
    }

    public function feeGraceDays(): int
    {
        return (int) $this->get('fee_grace_days', config('institute.fee_grace_days', 0));
    }

    public function feeGraceDaysFor(int $branchId): int
    {
        return (int) ($this->valuesFor($branchId)['fee_grace_days']
            ?? $this->valuesFor(null)['fee_grace_days']
            ?? config('institute.fee_grace_days', 0));
    }

    public function studentNumberPrefix(): string
    {
        return (string) $this->get('student_number_prefix', config('institute.student_number_prefix', 'INS'));
    }

    public function studentNumberPadding(): int
    {
        return (int) $this->get('student_number_padding', config('institute.student_number_padding', 5));
    }

    public function attendanceThresholdPercent(): int
    {
        return (int) $this->get(
            'attendance_threshold_percent',
            config('institute.attendance_threshold_percent', 75),
        );
    }

    public function attendanceThresholdPercentFor(int $branchId): int
    {
        return (int) ($this->valuesFor($branchId)['attendance_threshold_percent']
            ?? $this->valuesFor(null)['attendance_threshold_percent']
            ?? config('institute.attendance_threshold_percent', 75));
    }

    /**
     * @return array<string, mixed>
     */
    private function valuesFor(?int $branchId): array
    {
        $cached = $this->cache->rememberForever(
            $this->cacheKey($branchId),
            fn (): array => Setting::query()
                ->when(
                    $branchId === null,
                    fn ($query) => $query->whereNull('branch_id'),
                    fn ($query) => $query->where('branch_id', $branchId),
                )
                ->pluck('value', 'key')
                ->all(),
        );

        return is_array($cached) ? $cached : [];
    }

    private function cacheKey(?int $branchId): string
    {
        return self::CACHE_PREFIX.':'.($branchId === null ? 'global' : 'branch:'.$branchId);
    }
}
