<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserBlock;

/** STUB of the contract; replaced at merge by the real service. */
class UserBlockService
{
    public function block(User $blocker, User $blocked): UserBlock
    {
        return UserBlock::firstOrCreate(['blocker_id' => $blocker->getKey(), 'blocked_id' => $blocked->getKey()]);
    }

    public function unblock(User $blocker, User $blocked): void
    {
        UserBlock::where('blocker_id', $blocker->getKey())->where('blocked_id', $blocked->getKey())->delete();
    }

    public function isBlockedBetween(User $a, User $b): bool
    {
        return $this->hasBlocked($a, $b) || $this->hasBlocked($b, $a);
    }

    public function hasBlocked(User $blocker, User $blocked): bool
    {
        return UserBlock::where('blocker_id', $blocker->getKey())->where('blocked_id', $blocked->getKey())->exists();
    }

    /** @return array<int,int> */
    public function blockedUserIds(User $user): array
    {
        return UserBlock::where('blocker_id', $user->getKey())->pluck('blocked_id')->all();
    }

    /** @return array<int,int> */
    public function blockedByUserIds(User $user): array
    {
        return UserBlock::where('blocked_id', $user->getKey())->pluck('blocker_id')->all();
    }
}
