<?php

namespace App\Filament\Widgets;

use App\Models\Inspector;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class InspectorRosterWidget extends TableWidget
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
            ->heading('Inspector roster')
            ->description('Onboarding and eligibility status (blueprint §26)')
            ->query(fn (): Builder => Inspector::query()->with('user:id,name')->latest())
            ->columns([
                TextColumn::make('user.name')->label('Inspector'),
                TextColumn::make('organisation_name')->label('Organisation')->placeholder('—'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst($state))
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'pending' => 'warning',
                        'suspended', 'deactivated' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('identity_verified_at')->label('Identity verified')->date('d M Y')->placeholder('No'),
                TextColumn::make('agreement_accepted_at')->label('Agreement accepted')->date('d M Y')->placeholder('No'),
                TextColumn::make('coverage_regions')
                    ->label('Coverage')
                    ->formatStateUsing(fn (?array $state): string => $state ? implode(', ', $state) : '—'),
            ])
            ->paginated([5, 10])
            ->recordUrl(fn (): string => \App\Filament\Resources\Inspectors\InspectorResource::getUrl('index'));
    }
}
