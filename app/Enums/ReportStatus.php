<?php

namespace App\Enums;

/** Lifecycle of a content report. Mirrors the content_reports_status_check constraint. */
enum ReportStatus: string
{
    /** Waiting for staff. */
    case Open = 'open';

    /** Reviewed; no action needed. */
    case Dismissed = 'dismissed';

    /** Reviewed; staff acted (see `resolution`). */
    case Actioned = 'actioned';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Dismissed => 'Dismissed',
            self::Actioned => 'Action taken',
        };
    }
}
