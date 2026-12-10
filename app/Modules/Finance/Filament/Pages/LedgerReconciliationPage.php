<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Pages;

use App\Modules\Finance\Support\LedgerReconciliation;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use BackedEnum;
use Carbon\Carbon;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class LedgerReconciliationPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|\UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 31;

    protected string $view = 'finance.reconciliation';

    public string $from = '';

    public string $to = '';

    public string $branchId = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('finance.report.view');
    }

    public function getTitle(): Htmlable|string
    {
        return __('finance.reconciliation.title');
    }

    public function mount(): void
    {
        $this->from = now()->startOfMonth()->toDateString();
        $this->to = now()->toDateString();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        [$from, $to] = $this->range();
        $branchId = $this->resolveBranchId();

        $report = LedgerReconciliation::reconcile(
            $branchId === null ? null : (string) $branchId,
            Carbon::parse($from),
            Carbon::parse($to),
        );

        return [
            'report' => $report,
            'fromDate' => $from,
            'toDate' => $to,
            'branchOptions' => $this->branchOptions($branchId),
            'branchName' => $branchId === null ? null : ($this->branchOptions($branchId)[$branchId] ?? null),
        ];
    }

    private function resolveBranchId(): ?int
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return null;
        }

        if (! $user->isSuperAdmin()) {
            return $user->branch_id;
        }

        return $this->branchId === '' ? null : (int) $this->branchId;
    }

    /** @return array<int, string> */
    private function branchOptions(?int $branchId): array
    {
        $query = Branch::query()->orderBy('name');

        if (! (bool) auth()->user()?->isSuperAdmin()) {
            if ($branchId === null) {
                return [];
            }

            $query->whereKey($branchId);
        }

        /** @var array<int, string> $options */
        $options = $query->pluck('name', 'id')->all();

        return $options;
    }

    /** @return array{0: string, 1: string} */
    private function range(): array
    {
        $from = $this->from !== '' ? $this->from : now()->startOfMonth()->toDateString();
        $to = $this->to !== '' ? $this->to : now()->toDateString();

        return $from <= $to ? [$from, $to] : [$to, $from];
    }
}
