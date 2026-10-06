<?php

namespace App\Services;

use App\Enums\ReportableKind;
use App\Enums\ReportReason;
use App\Models\ContentReport;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** STUB of the contract; replaced at merge by the real service. */
class ContentReportService
{
    public function report(User $reporter, ReportableKind $kind, int $id, ReportReason $reason, ?string $note = null): ContentReport
    {
        if (! $this->canReport($reporter, $kind, $id)) {
            throw ValidationException::withMessages(['target' => 'Not reportable.']);
        }

        return ContentReport::firstOrCreate(
            ['reporter_id' => $reporter->getKey(), 'reportable_type' => $kind->value, 'reportable_id' => $id, 'status' => 'open'],
            ['reason' => $reason->value, 'note' => $note],
        );
    }

    public function canReport(User $reporter, ReportableKind $kind, int $id): bool
    {
        return $kind->modelClass()::query()->whereKey($id)->exists();
    }
}
