<?php

namespace App\Filament\Widgets;

use App\Models\RiskAssessment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Latest risk assessment per company (blueprint §7 — rows are appended, never
 * overwritten, so "latest" means the highest id per company_id), filtered to
 * the two highest bands.
 */
class HighRiskCompaniesWidget extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('compliance.manage');
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Companies at high or critical risk')
            ->description('By latest supplier risk assessment (blueprint §7)')
            ->query(
                fn (): Builder => RiskAssessment::query()
                    ->whereIn('id', function ($query): void {
                        $query->selectRaw('MAX(id)')
                            ->from('risk_assessments')
                            ->groupBy('company_id');
                    })
                    ->whereIn('risk_band', ['high', 'critical'])
                    ->with('company:id,legal_name,trade_name')
                    ->orderByDesc('composite_score')
            )
            ->columns([
                TextColumn::make('company.name')->label('Company'),
                TextColumn::make('risk_band')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucwords(str_replace('_', ' ', $state)))
                    ->color(fn (string $state): string => $state === 'critical' ? 'danger' : 'warning'),
                TextColumn::make('composite_score')->label('Score')->sortable(),
                TextColumn::make('compliance_risk')->label('Compliance dimension'),
                TextColumn::make('computed_at')->label('Computed')->since(),
            ])
            ->paginated([5, 10]);
    }
}
