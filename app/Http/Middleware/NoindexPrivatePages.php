<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps authentication, account, transactional and token-bearing pages out of
 * search indexes. Adds `X-Robots-Tag: noindex, nofollow` on the response, and
 * the shared layout reads {@see self::matches()} so the <meta name="robots">
 * agrees. This is a safety net on top of each view's own `noindex` prop: a new
 * or partially-marked view under one of these paths can never leak.
 */
class NoindexPrivatePages
{
    /** Path patterns (Request::is syntax) that must never be indexed. */
    public const PATTERNS = [
        'login', 'login/*',
        'register', 'register/*',
        'forgot-password', 'reset-password/*', 'password/*',
        'email/*',
        'account', 'account/*',
        'dashboard', 'dashboard/*',
        'messages', 'messages/*',
        'search',
        'inquiry/*',
        'billing', 'billing/*',
        'orders', 'orders/*',
        'disputes', 'disputes/*',
        'payments/*',
        'track/*',
        'verify/*',
    ];

    /** /request-quote itself and its two alternate forms stay indexable; everything below it does not. */
    private const RFQ_INDEXABLE = ['request-quote/manufacturing', 'request-quote/transport'];

    public static function matches(Request $request): bool
    {
        if ($request->is('request-quote/*') && ! $request->is(...self::RFQ_INDEXABLE)) {
            return true;
        }

        return $request->is(...self::PATTERNS);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (self::matches($request)) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
