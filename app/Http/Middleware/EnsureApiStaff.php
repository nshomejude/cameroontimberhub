<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\Api\ApiException;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for the staff admin API (/api/v1/staff/{companies,documents,dashboard,
 * moderation}): the bearer token's owner must hold a platform staff role.
 * Buyers and suppliers get 403 `staff_only` (same status the existing staff
 * support inbox uses for non-staff). Per-action permission checks happen in
 * the controllers (see StaffAdminController::requirePermission()).
 */
class EnsureApiStaff
{
    public const CODE = 'staff_only';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isStaff()) {
            throw new ApiException(403, self::CODE, 'This endpoint is restricted to platform staff.');
        }

        return $next($request);
    }
}
