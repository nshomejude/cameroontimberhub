<?php

namespace App\Filament\Widgets;

use App\Models\Inspection;
use App\Models\Inspector;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Inspector Workspace (curated dashboard): the independent inspection
 * network's queue (blueprint §26/§27), for staff holding compliance.manage
 * — inspectors and inspections sit under compliance authority per the §88
 * segregation-of-duties matrix.
 */
class InspectorStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('compliance.manage');
    }

    protected function getStats(): array
    {
        $eligible = Inspector::query()->eligible()->count();

        $pending = Inspection::query()->whereNull('performed_at')->whereNull('finalised_at')->count();

        $overdue = Inspection::query()
            ->whereNull('performed_at')
            ->whereNotNull('scheduled_for')
            ->whereDate('scheduled_for', '<', today())
            ->count();

        $finalisedThisMonth = Inspection::query()
            ->whereMonth('finalised_at', now()->month)
            ->whereYear('finalised_at', now()->year)
            ->count();

        return [
            Stat::make('Eligible inspectors', $eligible)
                ->description('Identity-verified, agreement accepted, active')
                ->color('success'),
            Stat::make('Inspections pending', $pending)
                ->description('Not yet performed or finalised')
                ->color($pending > 0 ? 'warning' : 'success'),
            Stat::make('Overdue', $overdue)
                ->description('Past scheduled date, not performed')
                ->color($overdue > 0 ? 'danger' : 'success'),
            Stat::make('Finalised this month', $finalisedThisMonth)
                ->color('info'),
        ];
    }
}
