<?php

namespace App\Models;

use App\Enums\ReportableKind;
use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A user report about a message, listing, company, user or conversation. */
class ContentReport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'reportable_type' => ReportableKind::class,
            'reason' => ReportReason::class,
            'status' => ReportStatus::class,
            'reviewed_at' => 'datetime',
            'snapshot' => 'array',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** The reported record, or null if it has since been deleted. */
    public function reportable(): ?Model
    {
        return $this->reportable_type->modelClass()::query()->find($this->reportable_id);
    }

    public function isOpen(): bool
    {
        return $this->status === ReportStatus::Open;
    }
}
