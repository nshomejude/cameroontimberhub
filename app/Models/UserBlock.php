<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One user blocking another. Enforcement lives in App\Services\UserBlockService. */
class UserBlock extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        $flush = fn () => app(\App\Services\UserBlockService::class)->flush();

        static::saved($flush);
        static::deleted($flush);
    }

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocker_id');
    }

    public function blocked(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_id');
    }
}
