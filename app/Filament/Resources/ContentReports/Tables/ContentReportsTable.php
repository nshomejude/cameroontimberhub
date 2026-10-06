<?php

namespace App\Filament\Resources\ContentReports\Tables;

use App\Enums\ReportableKind;
use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ContentReportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['reporter:id,name', 'reportedUser:id,name']))
            ->columns([
                TextColumn::make('created_at')->label('Reported')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('reportable_type')->label('Kind')->badge()
                    ->formatStateUsing(fn (ReportableKind $state): string => ucfirst($state->value)),
                TextColumn::make('reason')->badge()
                    ->formatStateUsing(fn (ReportReason $state): string => $state->label()),
                TextColumn::make('reporter.name')->label('Reporter')->placeholder('—'),
                TextColumn::make('reportedUser.name')->label('Reported user')->placeholder('—'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (ReportStatus $state): string => $state->label())
                    ->color(fn (ReportStatus $state): string => match ($state) {
                        ReportStatus::Open => 'warning',
                        ReportStatus::Dismissed => 'gray',
                        ReportStatus::Actioned => 'success',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(ReportStatus::cases())->mapWithKeys(fn (ReportStatus $s) => [$s->value => $s->label()])->all())
                    ->default(ReportStatus::Open->value),
                SelectFilter::make('reason')
                    ->options(collect(ReportReason::cases())->mapWithKeys(fn (ReportReason $s) => [$s->value => $s->label()])->all()),
                SelectFilter::make('reportable_type')->label('Kind')
                    ->options(collect(ReportableKind::cases())->mapWithKeys(fn (ReportableKind $s) => [$s->value => ucfirst($s->value)])->all()),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
