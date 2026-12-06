<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Curated workspace dashboard: a platform-wide read of the buyer
 * procurement pipeline (RFQ -> Quote -> Order), for staff who triage buyer
 * demand (rfqs.triage). See BuyerProcurementStatsWidget and
 * BuyerProcurementOrdersWidget for the underlying queries.
 */
class BuyerProcurementWorkspace extends Page
{
    protected string $view = 'filament.pages.empty-workspace';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static string|\UnitEnum|null $navigationGroup = 'Workspaces';

    protected static ?string $navigationLabel = 'Buyer Procurement';

    protected static ?string $title = 'Buyer Procurement Workspace';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('rfqs.triage');
    }

    protected function getHeaderWidgets(): array
    {
        return [
            \App\Filament\Widgets\BuyerProcurementStatsWidget::class,
            \App\Filament\Widgets\BuyerProcurementOrdersWidget::class,
        ];
    }
}
