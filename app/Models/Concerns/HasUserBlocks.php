<?php

namespace App\Models\Concerns;

use App\Models\UserBlock;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Block relations on User. Policy and enforcement live in App\Services\UserBlockService. */
trait HasUserBlocks
{
    /** Blocks this user created. */
    public function blocksGiven(): HasMany
    {
        return $this->hasMany(UserBlock::class, 'blocker_id');
    }

    /** Blocks other users created against this user. */
    public function blocksReceived(): HasMany
    {
        return $this->hasMany(UserBlock::class, 'blocked_id');
    }
}
