<?php

namespace App\Filament\Widgets;

use App\Enums\OrderStatus;
use App\Models\Order;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class BuyerProcurementOrdersWidget extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('rfqs.triage');
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Orders in progress')
            ->description('Not yet completed or cancelled, newest first')
            ->query(
                fn (): Builder => Order::query()
                    ->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value])
                    ->with(['company:id,legal_name,trade_name', 'user:id,name'])
                    ->latest('awarded_at')
            )
            ->columns([
                TextColumn::make('id')->label('Order #')->prefix('#'),
                TextColumn::make('company.name')->label('Supplier'),
                TextColumn::make('user.name')->label('Buyer'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (OrderStatus $state): string => $state->label())
                    ->color(fn (OrderStatus $state): string => $state->color()),
                TextColumn::make('total_amount')
                    ->label('Value')
                    ->formatStateUsing(fn (Order $record): string => $record->money($record->total_amount)),
                TextColumn::make('awarded_at')->label('Awarded')->date('d M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(OrderStatus::options()),
            ])
            ->defaultSort('awarded_at', 'desc')
            ->paginated([5, 10])
            ->recordUrl(fn (): string => \App\Filament\Resources\Orders\OrderResource::getUrl('index'));
    }
}
