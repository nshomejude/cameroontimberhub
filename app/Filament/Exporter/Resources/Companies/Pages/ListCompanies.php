<?php

namespace App\Filament\Exporter\Resources\Companies\Pages;

use App\Filament\Exporter\Resources\Companies\CompanyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCompanies extends ListRecords
{
    protected static string $resource = CompanyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->visible(fn (): bool => static::getResource()::canCreate()),
        ];
    }
}
