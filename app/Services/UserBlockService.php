<?php

namespace App\Services;

use App\Exceptions\Api\CannotBlockException;
use App\Models\Conversation;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Support\Facades\DB;

/**
 * The single decision point for user blocks.
 *
 * A block is stored one-directionally (blocker -> blocked) but enforced in both
 * directions for contact: neither side can start a conversation or write in
 * one. Id lists are memoised per user id for the lifetime of this instance and
 * flushed whenever a UserBlock row is written or deleted (see UserBlock::booted),
 * so list endpoints cost at most one query per user however many rows render.
 */
class UserBlockService
{
    /** @var array<int, list<int>> */
    private array $given = [];

    /** @var array<int, list<int>> */
    private array $received = [];

    /** @var array<int, list<int>> */
    private array $companiesBlockingBuyer = [];

    /** Block $blocked as $blocker. Idempotent; returns the (possibly pre-existing) row. */
    public function block(User $blocker, User $blocked): UserBlock
    {
        if ((int) $blocker->getKey() === (int) $blocked->getKey()) {
            throw new CannotBlockException('You cannot block yourself.');
        }

        if ($blocked->isStaff()) {
            throw new CannotBlockException;
        }

        $block = UserBlock::query()->firstOrCreate([
            'blocker_id' => $blocker->getKey(),
            'blocked_id' => $blocked->getKey(),
        ]);

        $this->flush();

        return $block;
    }

    public function unblock(User $blocker, User $blocked): void
    {
        UserBlock::query()
            ->where('blocker_id', $blocker->getKey())
            ->where('blocked_id', $blocked->getKey())
            ->get()
            ->each->delete();

        $this->flush();
    }

    /** True if either user has blocked the other. */
    public function isBlockedBetween(User $a, User $b): bool
    {
        return $this->hasBlocked($a, $b) || $this->hasBlocked($b, $a);
    }

    public function hasBlocked(User $blocker, User $blocked): bool
    {
        return in_array((int) $blocked->getKey(), $this->blockedUserIds($blocker), true);
    }

    /** @return list<int> users this user has blocked */
    public function blockedUserIds(User $user): array
    {
        return $this->given[(int) $user->getKey()] ??= UserBlock::query()
            ->where('blocker_id', $user->getKey())
            ->pluck('blocked_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @return list<int> users who have blocked this user */
    public function blockedByUserIds(User $user): array
    {
        return $this->received[(int) $user->getKey()] ??= UserBlock::query()
            ->where('blocked_id', $user->getKey())
            ->pluck('blocker_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** Drop every memoised list. */
    public function flush(): void
    {
        $this->given = [];
        $this->received = [];
        $this->companiesBlockingBuyer = [];
    }

    /* ------------------------------------------------------- conversations */

    /**
     * Block state of conversations, in ONE query. A conversation is blocked
     * when its buyer and any member of its supplier company have a block in
     * either direction; `blocked_by_me` when $viewer is the one who blocked.
     * Only blocked conversations appear in the result.
     *
     * @param  list<int>  $conversationIds
     * @return array<int, array{blocked: bool, blocked_by_me: bool}>
     */
    public function conversationStates(?User $viewer, array $conversationIds): array
    {
        if ($conversationIds === []) {
            return [];
        }

        $viewerId = (int) ($viewer?->getKey() ?? 0);

        $rows = DB::table('conversations as c')
            ->join('company_user as cu', 'cu.company_id', '=', 'c.company_id')
            ->join('user_blocks as b', function ($join) {
                $join->on(fn ($q) => $q->whereColumn('b.blocker_id', 'c.user_id')->whereColumn('b.blocked_id', 'cu.user_id'))
                    ->orOn(fn ($q) => $q->whereColumn('b.blocker_id', 'cu.user_id')->whereColumn('b.blocked_id', 'c.user_id'));
            })
            ->whereIn('c.id', $conversationIds)
            ->groupBy('c.id')
            ->select('c.id', DB::raw('max(case when b.blocker_id = '.$viewerId.' then 1 else 0 end) as by_me'))
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->id] = ['blocked' => true, 'blocked_by_me' => (int) $row->by_me === 1];
        }

        return $out;
    }

    /**
     * The user id of the OTHER person in each conversation, for the Block action.
     * Company-side viewer: the buyer. Buyer viewer: the company-side person who
     * most recently sent a message (null until someone from the company has
     * replied). Two queries at most for a whole page; never one per row.
     *
     * @param  list<int>  $conversationIds
     * @return array<int, int|null>
     */
    public function counterpartyUserIds(?User $viewer, array $conversationIds): array
    {
        if ($viewer === null || $conversationIds === []) {
            return [];
        }

        $viewerId = (int) $viewer->getKey();
        $out = [];
        $buyerSide = [];

        foreach (DB::table('conversations')->whereIn('id', $conversationIds)->get(['id', 'user_id']) as $row) {
            if ((int) $row->user_id === $viewerId) {
                $buyerSide[] = (int) $row->id;
                $out[(int) $row->id] = null;
            } else {
                $out[(int) $row->id] = (int) $row->user_id;
            }
        }

        if ($buyerSide !== []) {
            $marks = implode(',', array_fill(0, count($buyerSide), '?'));
            $rows = DB::select(
                'select distinct on (m.conversation_id) m.conversation_id, m.sender_user_id
                 from messages m
                 join conversations c on c.id = m.conversation_id
                 join company_user cu on cu.company_id = c.company_id and cu.user_id = m.sender_user_id
                 where m.conversation_id in ('.$marks.')
                 order by m.conversation_id, m.id desc',
                $buyerSide,
            );

            foreach ($rows as $row) {
                $out[(int) $row->conversation_id] = (int) $row->sender_user_id;
            }
        }

        return $out;
    }

    /** @return array{blocked: bool, blocked_by_me: bool} */
    public function conversationState(?User $viewer, Conversation $conversation): array
    {
        return $this->conversationStates($viewer, [(int) $conversation->getKey()])[(int) $conversation->getKey()]
            ?? ['blocked' => false, 'blocked_by_me' => false];
    }

    public function isConversationBlocked(Conversation $conversation): bool
    {
        return $this->conversationState(null, $conversation)['blocked'];
    }

    /** Would a thread between this buyer and company be blocked (either direction, any member)? */
    public function isBuyerBlockedWithCompany(User $buyer, int $companyId): bool
    {
        return DB::table('company_user as cu')
            ->join('user_blocks as b', function ($join) use ($buyer) {
                $join->on(fn ($q) => $q->where('b.blocker_id', $buyer->getKey())->whereColumn('b.blocked_id', 'cu.user_id'))
                    ->orOn(fn ($q) => $q->where('b.blocked_id', $buyer->getKey())->whereColumn('b.blocker_id', 'cu.user_id'));
            })
            ->where('cu.company_id', $companyId)
            ->exists();
    }

    /**
     * Companies where some member has blocked this user (RFQ routing:
     * blocker = company member, blocked = RFQ owner user). Memoised per user.
     *
     * @return list<int>
     */
    public function companyIdsBlockingUser(User $buyer): array
    {
        return $this->companiesBlockingBuyer[(int) $buyer->getKey()] ??= DB::table('company_user as cu')
            ->join('user_blocks as b', 'b.blocker_id', '=', 'cu.user_id')
            ->where('b.blocked_id', $buyer->getKey())
            ->distinct()
            ->pluck('cu.company_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
