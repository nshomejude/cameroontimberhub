<?php

namespace App\Filament\Widgets;

use App\Models\Inspection;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class InspectionQueueWidget extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('compliance.manage');
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Inspection queue')
            ->description('Not yet performed, soonest scheduled date first')
            ->query(
                fn (): Builder => Inspection::query()
                    ->whereNull('performed_at')
                    ->with(['inspector.user:id,name', 'timberLot:id,lot_number'])
                    ->orderByRaw('scheduled_for IS NULL, scheduled_for asc')
            )
            ->columns([
                TextColumn::make('id')->label('Inspection #')->prefix('#'),
                TextColumn::make('inspection_type')
                    ->label('Type')
                    ->formatStateUsing(fn (string $state): string => ucwords(str_replace('_', ' ', $state))),
                TextColumn::make('timberLot.lot_number')->label('Lot')->placeholder('—'),
                TextColumn::make('inspector.user.name')->label('Inspector')->placeholder('Unassigned'),
                TextColumn::make('scheduled_for')
                    ->label('Scheduled')
                    ->date('d M Y')
                    ->placeholder('Not scheduled')
                    ->color(fn (?\Illuminate\Support\Carbon $state): ?string => $state?->isPast() ? 'danger' : null)
                    ->sortable(),
            ])
            ->paginated([5, 10])
            ->recordUrl(fn (): string => \App\Filament\Resources\Inspections\InspectionResource::getUrl('index'));
    }
}
