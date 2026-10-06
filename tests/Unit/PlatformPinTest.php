<?php


/*
 * Guards against the 2026-10-06 outage: dependencies were locked that required
 * PHP >= 8.4.1 while production serves PHP 8.3. Local dev/CI run 8.4, so only a
 * lockfile-level check can catch it.
 */

/**
 * Minimal PHP-constraint matcher (composer/semver is not a runtime dependency).
 * Supports ||, |, AND by space/comma, ^, ~, wildcards, hyphen ranges and
 * comparison operators, which covers every `require.php` seen in lockfiles.
 */
function phpConstraintSatisfied(string $version, string $constraint): bool
{
    $v = array_pad(array_map('intval', explode('.', $version)), 3, 0);
    $cmp = fn (array $a, array $b) => version_compare(implode('.', $a), implode('.', $b));
    $pad = fn (string $s) => array_pad(array_map('intval', explode('.', $s)), 3, 0);

    foreach (preg_split('/\s*\|\|?\s*/', trim($constraint)) as $orPart) {
        $orPart = preg_replace('/(\d)\s+-\s+(\d)/', '$1 - $2', trim($orPart));
        if (preg_match('/^(\S+) - (\S+)$/', $orPart, $m)) {
            if ($cmp($v, $pad($m[1])) >= 0 && $cmp($v, $pad($m[2])) <= 0) {
                return true;
            }

            continue;
        }
        $ok = true;
        foreach (preg_split('/(?<![<>=!~^])\s+|\s*,\s*/', $orPart) as $term) {
            $term = trim(preg_replace('/^v/', '', $term));
            if ($term === '' || $term === '*') {
                continue;
            }
            if (! preg_match('/^(\^|~|>=|<=|!=|<>|>|<|=)?\s*v?(\d+(?:\.\d+)*)(\.\*|\.x)?(?:-[\w.]+)?(?:@\w+)?$/', $term, $m)) {
                throw new RuntimeException("Unparseable PHP constraint: {$constraint}");
            }
            [$op, $num, $wild] = [$m[1] ?? '', $m[2], $m[3] ?? ''];
            $parts = explode('.', $num);
            $lo = $pad($num);
            if ($wild !== '' || ($op === '' && count($parts) < 3 && str_contains($term, '*'))) {
                $hi = $lo;
                $hi[count($parts) - 1]++;
                $ok = $ok && $cmp($v, $lo) >= 0 && $cmp($v, $hi) < 0;
            } elseif ($op === '^') {
                $hi = [0, 0, 0];
                $i = 0;
                while ($i < 2 && ($lo[$i] ?? 0) === 0 && $i < count($parts) - 1) {
                    $i++;
                }
                $hi = array_slice($lo, 0, $i);
                $hi[] = $lo[$i] + 1;
                $ok = $ok && $cmp($v, $lo) >= 0 && $cmp($v, array_pad($hi, 3, 0)) < 0;
            } elseif ($op === '~') {
                $idx = max(count($parts) - 2, 0);
                $hi = array_pad(array_slice($lo, 0, $idx), $idx, 0);
                $hi[] = $lo[$idx] + 1;
                $ok = $ok && $cmp($v, $lo) >= 0 && $cmp($v, array_pad($hi, 3, 0)) < 0;
            } else {
                $c = $cmp($v, $lo);
                $ok = $ok && match ($op) {
                    '>=' => $c >= 0, '<=' => $c <= 0, '>' => $c > 0, '<' => $c < 0,
                    '!=', '<>' => $c !== 0, default => $c === 0,
                };
            }
        }
        if ($ok) {
            return true;
        }
    }

    return false;
}

function platformPin(): string
{
    $composer = json_decode(file_get_contents(dirname(__DIR__, 2).'/composer.json'), true);

    return $composer['config']['platform']['php'] ?? '';
}

it('pins config.platform.php in composer.json', function () {
    $pin = platformPin();

    expect($pin)->not->toBe('')
        ->and(preg_match('/^\d+\.\d+(\.\d+)?$/', $pin))->toBe(1);
});

it('has every locked package satisfiable by the pinned PHP version', function () {
    $pin = platformPin();
    $lock = json_decode(file_get_contents(dirname(__DIR__, 2).'/composer.lock'), true);

    $packages = array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []);
    expect($packages)->not->toBeEmpty();

    $offenders = [];
    foreach ($packages as $package) {
        $constraint = $package['require']['php'] ?? null;
        if ($constraint === null) {
            continue;
        }
        if (! phpConstraintSatisfied($pin, $constraint)) {
            $offenders[] = "{$package['name']} {$package['version']} requires php {$constraint}";
        }
    }

    expect($offenders)->toBe([], "Packages incompatible with pinned PHP {$pin}:\n".implode("\n", $offenders));
});

it('requires a root php constraint that admits the pinned version', function () {
    $composer = json_decode(file_get_contents(dirname(__DIR__, 2).'/composer.json'), true);
    $root = $composer['require']['php'] ?? null;

    expect($root)->not->toBeNull()
        ->and(phpConstraintSatisfied(platformPin(), $root))->toBeTrue();
});


it('constraint matcher self-check', function () {
    expect(phpConstraintSatisfied('8.3.0', '^8.2'))->toBeTrue()
        ->and(phpConstraintSatisfied('8.3.0', '>=8.4.1'))->toBeFalse()
        ->and(phpConstraintSatisfied('8.3.0', '^8.4'))->toBeFalse()
        ->and(phpConstraintSatisfied('8.3.0', '^7.4 || ^8.0'))->toBeTrue()
        ->and(phpConstraintSatisfied('8.3.0', '~8.4.0'))->toBeFalse()
        ->and(phpConstraintSatisfied('8.3.0', '>=8.1 <8.4'))->toBeTrue()
        ->and(phpConstraintSatisfied('8.3.0', '8.3.*'))->toBeTrue()
        ->and(phpConstraintSatisfied('8.3.0', '>=8.0.2,<8.3'))->toBeFalse();
});
