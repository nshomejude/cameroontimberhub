<?php

namespace App\Support;

/**
 * The demo personas reachable through one-click logins: the entries of
 * `config('demo.personas')` whose key is also in `config('demo.whitelist')`.
 * Single source of truth for the web login page, the web login route and
 * the API persona list / login.
 */
final class DemoPersonas
{
    /** @return array<string, array<string, mixed>> */
    public static function allowed(): array
    {
        $whitelist = array_map('strval', (array) config('demo.whitelist', []));

        return array_intersect_key(
            (array) config('demo.personas', []),
            array_flip($whitelist),
        );
    }
}
