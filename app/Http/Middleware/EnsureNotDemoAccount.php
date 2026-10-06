<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\DemoPersonas;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a mutation that could lock out or hijack a shared demo account.
 * API / JSON callers get 403 `demo_account_protected`; web form posts are
 * sent back with an `account` error. Usage: `demo.protect` or
 * `demo.protect:Demo accounts cannot be deleted.` (custom message).
 */
class EnsureNotDemoAccount
{
    public function handle(Request $request, Closure $next, ?string $message = null): Response
    {
        if (! DemoPersonas::isDemoUser($request->user())) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            DemoPersonas::assertNotDemo($request->user(), $message);
        }

        return back()->withErrors(['account' => $message ?? DemoPersonas::message()]);
    }
}
