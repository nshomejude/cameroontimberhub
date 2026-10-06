<?php

namespace App\Filament\Resources\ContentReports\Schemas;

use App\Enums\ReportableKind;
use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\ContentReport;
use App\Services\ContentReportModerationService;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ContentReportInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $service = fn (): ContentReportModerationService => app(ContentReportModerationService::class);

        // TextEntry escapes its state; nothing here uses ->html().
        return $schema->components([
            Section::make('Report')->columns(3)->schema([
                TextEntry::make('status')->badge()->formatStateUsing(fn (ReportStatus $state): string => $state->label()),
                TextEntry::make('reportable_type')->label('Kind')->formatStateUsing(fn (ReportableKind $state): string => ucfirst($state->value)),
                TextEntry::make('reason')->formatStateUsing(fn (ReportReason $state): string => $state->label()),
                TextEntry::make('reporter.name')->label('Reporter')->placeholder('—'),
                TextEntry::make('reportedUser.name')->label('Reported user')->placeholder('—'),
                TextEntry::make('other_open_reports')->label('Other open reports about this user')
                    ->state(fn (ContentReport $r): int => $service()->otherOpenReportsAboutUser($r)),
                TextEntry::make('created_at')->label('Reported at')->dateTime('d M Y H:i'),
                TextEntry::make('note')->label('Reporter note')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Reported content')->schema([
                TextEntry::make('content_source')->label('Source')
                    ->state(fn (ContentReport $r): string => match ($service()->content($r)['source']) {
                        'live' => 'Live record',
                        'snapshot' => 'Snapshot taken when reported (the original was deleted)',
                        default => 'Unavailable (deleted, no snapshot)',
                    }),
                TextEntry::make('content_fields')->label('Content')
                    ->state(fn (ContentReport $r): array => collect($service()->content($r)['fields'])
                        ->map(fn (string $v, string $k): string => ucfirst(str_replace('_', ' ', $k)).': '.$v)->values()->all())
                    ->listWithLineBreaks()->placeholder('—'),
            ]),
            Section::make('Review')->columns(3)->visible(fn (ContentReport $r): bool => ! $r->isOpen())->schema([
                TextEntry::make('reviewer.name')->label('Reviewed by')->placeholder('—'),
                TextEntry::make('reviewed_at')->dateTime('d M Y H:i')->placeholder('—'),
                TextEntry::make('resolution')->placeholder('—'),
                TextEntry::make('resolution_note')->placeholder('—')->columnSpanFull(),
            ]),
        ]);
    }
}
