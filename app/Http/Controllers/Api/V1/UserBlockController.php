<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\UserBlockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Block / unblock other users and list the caller's own blocks. All policy
 * (self-block, staff accounts, idempotency) lives in UserBlockService.
 */
class UserBlockController extends Controller
{
    /** The list is capped, newest first. */
    private const MAX_LIST = 100;

    public function __construct(private readonly UserBlockService $blocks) {}

    public function store(Request $request, int $id): JsonResponse
    {
        $me = $request->user();
        $target = User::query()->findOrFail($id);

        $already = $this->blocks->hasBlocked($me, $target);
        $this->blocks->block($me, $target);

        return response()->json(
            ['data' => ['user_id' => (int) $target->getKey(), 'blocked' => true]],
            $already ? 200 : 201,
        );
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $target = User::query()->findOrFail($id);

        $this->blocks->unblock($request->user(), $target);

        return response()->json(['data' => ['user_id' => (int) $target->getKey(), 'blocked' => false]]);
    }

    public function index(Request $request): JsonResponse
    {
        $rows = UserBlock::query()
            ->where('blocker_id', $request->user()->getKey())
            ->with(['blocked:id,name', 'blocked.companies:companies.id,legal_name,trade_name'])
            ->orderByDesc('id')
            ->limit(self::MAX_LIST)
            ->get();

        return response()->json(['data' => $rows->filter(fn (UserBlock $b) => $b->blocked !== null)->map(fn (UserBlock $b) => [
            'user_id' => (int) $b->blocked_id,
            'name' => $b->blocked->name,
            'company_name' => $b->blocked->companies->first()?->name,
            'blocked_at' => $b->created_at?->toIso8601String(),
        ])->values()->all()]);
    }
}
