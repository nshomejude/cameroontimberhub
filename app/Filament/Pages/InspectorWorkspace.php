<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Curated workspace dashboard: the independent inspection network's queue
 * and roster (blueprint §26/§27), for staff holding compliance.manage —
 * inspectors and inspections sit under compliance authority per the §88
 * segregation-of-duties matrix. See InspectorStatsWidget,
 * InspectionQueueWidget and InspectorRosterWidget for the underlying
 * queries.
 */
class InspectorWorkspace extends Page
{
    protected string $view = 'filament.pages.empty-workspace';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static string|\UnitEnum|null $navigationGroup = 'Workspaces';

    protected static ?string $navigationLabel = 'Inspector';

    protected static ?string $title = 'Inspector Workspace';

    protected static ?int $navigationSort = 3;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('compliance.manage');
    }

    protected function getHeaderWidgets(): array
    {
        return [
            \App\Filament\Widgets\InspectorStatsWidget::class,
            \App\Filament\Widgets\InspectionQueueWidget::class,
            \App\Filament\Widgets\InspectorRosterWidget::class,
        ];
    }
}
