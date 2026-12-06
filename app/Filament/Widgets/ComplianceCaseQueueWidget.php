<?php

namespace App\Filament\Widgets;

use App\Enums\ComplianceCaseStatus;
use App\Models\ComplianceCase;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class ComplianceCaseQueueWidget extends TableWidget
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
            ->heading('Open compliance cases')
            ->description('Not yet closed, oldest first')
            ->query(
                fn (): Builder => ComplianceCase::query()
                    ->whereNull('closed_at')
                    ->with('assignedTo:id,name')
                    ->oldest('opened_at')
            )
            ->columns([
                TextColumn::make('id')->label('Case #')->prefix('#'),
                TextColumn::make('owner_type')
                    ->label('Entity type')
                    ->formatStateUsing(fn (?string $state): string => $state ? class_basename($state) : '—'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (ComplianceCaseStatus $state): string => $state->label())
                    ->color(fn (ComplianceCaseStatus $state): string => match ($state) {
                        ComplianceCaseStatus::HighRisk, ComplianceCaseStatus::Suspended => 'danger',
                        ComplianceCaseStatus::RemediationRequired => 'warning',
                        ComplianceCaseStatus::ApprovedForCthWorkflow => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('assignedTo.name')->label('Assigned to')->placeholder('Unassigned'),
                TextColumn::make('opened_at')->label('Opened')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(ComplianceCaseStatus::cases())
                    ->mapWithKeys(fn (ComplianceCaseStatus $s) => [$s->value => $s->label()])->all()),
            ])
            ->defaultSort('opened_at', 'asc')
            ->paginated([5, 10])
            ->recordUrl(fn (): string => \App\Filament\Resources\ComplianceCases\ComplianceCaseResource::getUrl('index'));
    }
}
