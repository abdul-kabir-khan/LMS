<?php

declare(strict_types=1);

namespace App\Modules\Platform\Filament\Widgets;

use App\Modules\Platform\Services\OfficeSummary;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

final class OfficeOverview extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        $actor = auth()->user();

        return $actor && $actor->isActive() && $actor->can('reporting.report.view')
            && ($actor->isSuperAdmin() || $actor->branch_id !== null);
    }

    /** @return list<Stat> */
    protected function getStats(): array
    {
        $totals = app(OfficeSummary::class)->forUser(auth()->user());
        $stats = [];
        if (isset($totals['occupied'])) {
            $stats[] = Stat::make(__('assessment.occupied'), $totals['occupied'].' / '.$totals['capacity'])
                ->description(__('assessment.held', ['count' => $totals['held']]));
            $stats[] = Stat::make(__('assessment.month'), $totals['month']);
        }
        foreach (['due', 'late_fees'] as $key) {
            if (isset($totals[$key])) {
                $stat = Stat::make(__('assessment.'.$key), $totals[$key])
                    ->color($totals[$key] ? 'warning' : 'success');
                if ($key === 'due' && StudentResource::canViewAny()) {
                    $stat->url(StudentResource::getUrl('index', ['filters' => ['expiring' => ['isActive' => true]]]));
                }
                $stats[] = $stat;
            }
        }

        return $stats;
    }
}
