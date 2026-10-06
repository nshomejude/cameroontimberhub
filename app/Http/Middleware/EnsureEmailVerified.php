<?php

namespace App\Http\Middleware;

use App\Exceptions\Api\ApiException;
use Closure;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for trade actions (create RFQ, submit quote, accept/place order, start
 * a conversation, submit company verification): the account's email must be
 * verified.
 *
 * API: 403 with the standard envelope and code `email_unverified`.
 * Web: redirect to the verification notice.
 *
 * Platform staff are exempt so a back-office account can never be locked out
 * of its own tooling by this gate. Guests are left to the `auth` middleware.
 */
class EnsureEmailVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null
            || ! $user instanceof MustVerifyEmail
            || $user->hasVerifiedEmail()
            || $user->hasAnyRole(EnsureBuyerAccount::STAFF_ROLES)) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            throw new ApiException(
                403,
                'email_unverified',
                'Verify your email address before performing this action.',
            );
        }

        return redirect()->guest(route('verification.notice'));
    }
}
