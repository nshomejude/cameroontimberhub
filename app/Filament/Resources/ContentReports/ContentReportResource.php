<?php

namespace App\Filament\Resources\ContentReports;

use App\Filament\Resources\ContentReports\Pages\ListContentReports;
use App\Filament\Resources\ContentReports\Pages\ViewContentReport;
use App\Filament\Resources\ContentReports\Schemas\ContentReportInfolist;
use App\Filament\Resources\ContentReports\Tables\ContentReportsTable;
use App\Models\ContentReport;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Staff moderation queue for user reports (messages, listings, companies,
 * users, conversations). Reports are created by users through the public
 * report flow, never authored here: read-only, decisions are header actions on
 * the view page, all delegated to ContentReportModerationService (shared with
 * the staff API). Gated by `inquiries.review`.
 */
class ContentReportResource extends Resource
{
    protected static ?string $model = ContentReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static ?string $recordTitleAttribute = 'id';

    public static function getNavigationLabel(): string
    {
        return __('messages.filament.nav.content_reports');
    }

    public static function getModelLabel(): string
    {
        return 'Report';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Reports';
    }

    public static function getNavigationGroup(): ?string
    {
        return __('messages.filament.groups.trust_safety');
    }

    public static function canViewAny(): bool
    {
        return static::allowed();
    }

    public static function canView($record): bool
    {
        return static::allowed();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function allowed(): bool
    {
        return (bool) auth()->user()?->can('inquiries.review');
    }

    public static function table(Table $table): Table
    {
        return ContentReportsTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ContentReportInfolist::configure($schema);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContentReports::route('/'),
            'view' => ViewContentReport::route('/{record}'),
        ];
    }
}
