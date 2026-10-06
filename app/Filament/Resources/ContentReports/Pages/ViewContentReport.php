<?php

namespace App\Filament\Resources\ContentReports\Pages;

use App\Filament\Resources\ContentReports\ContentReportResource;
use App\Models\ContentReport;
use App\Services\ContentReportModerationService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use RuntimeException;

/**
 * Review page for one report. The five decisions are header actions; each one
 * asks for confirmation and delegates to ContentReportModerationService (the
 * same code the staff API uses), which activity-logs with the staff actor and
 * refuses anything but an OPEN report. A refusal becomes a notification.
 */
class ViewContentReport extends ViewRecord
{
    protected static string $resource = ContentReportResource::class;

    protected function getHeaderActions(): array
    {
        $note = fn (bool $required, string $label = 'Note'): array => [
            Textarea::make('note')->label($label)->required($required)->minLength($required ? 10 : null)->maxLength(1000),
        ];

        return [
            $this->decision('dismiss', 'Dismiss', 'heroicon-o-x-circle', 'gray', $note(false),
                fn (ContentReportModerationService $s, ContentReport $r, array $d) => $s->dismiss($r, auth()->user(), $d['note'] ?? null),
                'Report dismissed'),

            $this->decision('unpublishListing', 'Unpublish listing', 'heroicon-o-eye-slash', 'warning', $note(false),
                fn (ContentReportModerationService $s, ContentReport $r, array $d) => $s->unpublishListing($r, auth()->user(), $d['note'] ?? null),
                'Listing unpublished'),

            $this->decision('requestSuspension', 'Request company suspension', 'heroicon-o-pause-circle', 'danger', $note(false),
                fn (ContentReportModerationService $s, ContentReport $r, array $d) => $s->requestSuspension($r, auth()->user(), $d['note'] ?? null),
                'Suspension requested — a different staff member must approve it',
                'This creates a pending suspension request. A different staff member must approve it before the company is actually suspended.'),

            $this->decision('warnUser', 'Warn user', 'heroicon-o-exclamation-triangle', 'warning', $note(true, 'Note to the user'),
                fn (ContentReportModerationService $s, ContentReport $r, array $d) => $s->warnUser($r, auth()->user(), $d['note']),
                'Warning sent',
                'The user receives a standard, neutral warning by e-mail and in the app, including your note. They are not told who reported them.'),

            $this->decision('markActioned', 'Mark actioned', 'heroicon-o-check-circle', 'success', $note(true, 'What was done'),
                fn (ContentReportModerationService $s, ContentReport $r, array $d) => $s->markActioned($r, auth()->user(), $d['note']),
                'Report marked as actioned'),
        ];
    }

    private function decision(string $name, string $label, string $icon, string $color, array $schema, \Closure $run, string $success, ?string $description = null): Action
    {
        return Action::make($name)->label($label)->icon($icon)->color($color)
            ->requiresConfirmation()
            ->modalDescription($description)
            ->schema($schema)
            ->visible(fn (): bool => ContentReportResource::allowed() && $this->getRecord()->isOpen())
            ->action(function (array $data) use ($run, $success): void {
                abort_unless(ContentReportResource::allowed(), 403);

                try {
                    $run(app(ContentReportModerationService::class), $this->getRecord(), $data);
                } catch (RuntimeException $e) {
                    Notification::make()->title('Action not possible')->body($e->getMessage())->danger()->send();
                    $this->record->refresh();

                    return;
                }

                $this->record->refresh();
                Notification::make()->title($success)->success()->send();
            });
    }
}
