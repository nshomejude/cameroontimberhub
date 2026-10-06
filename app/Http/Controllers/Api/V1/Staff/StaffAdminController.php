<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Staff;

use App\Exceptions\Api\ApiException;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Shared plumbing for the staff admin endpoints: per-action permission checks
 * against the canonical RBAC permissions, the invalid-transition mapping and
 * the paginated envelope. Business rules live in the services the Filament
 * admin resources already call — never here.
 */
abstract class StaffAdminController extends Controller
{
    /** 403 `permission_denied` unless the caller holds $permission (any of, when several). */
    protected function requirePermission(Request $request, string ...$permissions): void
    {
        $user = $request->user();

        foreach ($permissions as $permission) {
            if ($user?->can($permission)) {
                return;
            }
        }

        throw new ApiException(403, 'permission_denied', 'You do not have the permission required for this action.');
    }

    /** 422 `invalid_transition` — the action is not legal from the record's current state. */
    protected function invalidTransition(string $message): ApiException
    {
        return new ApiException(422, 'invalid_transition', $message);
    }

    /**
     * Run a service call, mapping its RuntimeException (an illegal state
     * transition) to a 422 `invalid_transition`.
     */
    protected function transition(\Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (RuntimeException $e) {
            throw $this->invalidTransition($e->getMessage());
        }
    }

    protected function perPage(Request $request): int
    {
        return max(1, min(50, (int) $request->query('per_page', 15)));
    }

    protected function paginated(LengthAwarePaginator $page, \Closure $map): JsonResponse
    {
        return response()->json([
            'data' => collect($page->items())->map($map)->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
            'links' => [
                'next' => $page->nextPageUrl(),
                'prev' => $page->previousPageUrl(),
            ],
        ]);
    }
}
