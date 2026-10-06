<?php

namespace App\Support;

use App\Exceptions\Api\ApiException;
use App\Models\User;

/**
 * The demo personas reachable through one-click logins: the entries of
 * `config('demo.personas')` whose key is also in `config('demo.whitelist')`.
 * Single source of truth for the web login page, the web login route and
 * the API persona list / login.
 *
 * Also the single definition of "is this a demo account" used to protect the
 * shared demo accounts from lock-out or take-over (see EnsureNotDemoAccount).
 */
final class DemoPersonas
{
    public const PROTECTED_CODE = 'demo_account_protected';

    /** @return array<string, array<string, mixed>> */
    public static function allowed(): array
    {
        $whitelist = array_map('strval', (array) config('demo.whitelist', []));

        return array_intersect_key(
            (array) config('demo.personas', []),
            array_flip($whitelist),
        );
    }

    /** True when the email is one of the configured demo persona emails. */
    public static function isDemoEmail(?string $email): bool
    {
        if ($email === null || trim($email) === '') {
            return false;
        }

        $email = strtolower(trim($email));

        foreach ((array) config('demo.personas', []) as $persona) {
            $candidate = is_array($persona) ? ($persona['email'] ?? null) : null;

            if (is_string($candidate) && strtolower($candidate) === $email) {
                return true;
            }
        }

        return false;
    }

    public static function isDemoUser(?User $user): bool
    {
        return $user !== null && self::isDemoEmail($user->email);
    }

    public static function message(): string
    {
        return __('Demo accounts cannot be changed this way.');
    }

    /** Throws the 403 `demo_account_protected` ApiException for a demo user. */
    public static function assertNotDemo(?User $user, ?string $message = null): void
    {
        if (self::isDemoUser($user)) {
            throw new ApiException(403, self::PROTECTED_CODE, $message ?? self::message());
        }
    }
}
