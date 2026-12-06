<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Curated workspace dashboard: the compliance case queue and supplier risk
 * posture, for staff holding compliance.manage (blueprint §88 segregation
 * of duties). See ComplianceCaseStatsWidget, ComplianceCaseQueueWidget and
 * HighRiskCompaniesWidget for the underlying queries.
 */
class ComplianceOfficerWorkspace extends Page
{
    protected string $view = 'filament.pages.empty-workspace';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Workspaces';

    protected static ?string $navigationLabel = 'Compliance Officer';

    protected static ?string $title = 'Compliance Officer Workspace';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('compliance.manage');
    }

    protected function getHeaderWidgets(): array
    {
        return [
            \App\Filament\Widgets\ComplianceCaseStatsWidget::class,
            \App\Filament\Widgets\ComplianceCaseQueueWidget::class,
            \App\Filament\Widgets\HighRiskCompaniesWidget::class,
        ];
    }
}
