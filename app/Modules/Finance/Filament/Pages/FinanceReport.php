<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Pages;

use App\Modules\Finance\Services\FinanceService;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use BackedEnum;
use Carbon\Carbon;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Finance report: money collected, money refunded and the net, summed from the
 * append-only ledger (FR-RPT-04).
 *
 * The date range is explicit rather than "this month" implicit, so a printed
 * figure always says which days it covers and can be reconciled with the
 * `ledger_entries` rows for those days. Figures are limited to one branch: the
 * reader's own, or whichever one a super administrator picks.
 */
class FinanceReport extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|\UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 30;

    protected string $view = 'finance.report';

    public string $from = '';

    public string $to = '';

    /** Selected branch id; empty string means every branch. */
    public string $branchId = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('finance.report.view');
    }

    public function getTitle(): string|Htmlable
    {
        return __('finance.report.title');
    }

    public function mount(): void
    {
        $this->from = now()->startOfMonth()->toDateString();
        $this->to = now()->toDateString();
    }

    /**
     * Rendered by the panel's own render(), which is what applies the Filament
     * layout; overriding render() here left Livewire on its default layout and
     * threw the page away.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        [$from, $to] = $this->range();
        $branchId = $this->resolveBranchId();
        $branchOptions = $this->branchOptions($branchId);

        // Named fromDate/toDate: the public $from/$to strings would otherwise
        // shadow these view values with the raw input.
        return [
            'report' => app(FinanceService::class)->ledgerReport(Carbon::parse($from), Carbon::parse($to), $branchId),
            'fromDate' => $from,
            'toDate' => $to,
            'branchOptions' => $branchOptions,
            // A printed report must name the branch it covers; null means all of them.
            'branchName' => $branchId === null ? null : ($branchOptions[$branchId] ?? null),
        ];
    }

    /**
     * The branch the figures are limited to, or null for every branch.
     *
     * Only a super administrator may read another branch or all of them at once,
     * so the selection is honoured for them alone: everyone else reports on their
     * own branch whatever the request carries.
     */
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
        // A cleared date input sends an empty string; fall back to the same
        // defaults mount() sets rather than reporting on an empty range.
        $from = $this->from !== '' ? $this->from : now()->startOfMonth()->toDateString();
        $to = $this->to !== '' ? $this->to : now()->toDateString();

        // An end before the start would silently report nothing, so read it as the
        // same range the other way round. ISO dates compare correctly as strings.
        return $from <= $to ? [$from, $to] : [$to, $from];
    }
}
