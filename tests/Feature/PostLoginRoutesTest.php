<?php

use App\Enums\CompanyStatus;
use App\Enums\OrganisationType;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoLoginSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Post-login crawler: log in as every account type, follow the landing page,
 * then request every internal link the rendered page offers plus every
 * Filament panel page the persona can reach. Nothing may 404 or 500.
 */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(DemoLoginSeeder::class);
    $this->seed(\Database\Seeders\PageSeeder::class);
});

/**
 * Deliberately gated URLs (403 expected), per persona. Empty means none.
 * path => reason.
 *
 * @return array<string, string>
 */
function postLoginAllowed403(string $persona): array
{
    return [];
}

function postLoginUser(string $persona): User
{
    if (config("demo.personas.{$persona}") !== null) {
        $user = User::where('email', config("demo.personas.{$persona}.email"))->firstOrFail();
    } elseif ($persona === 'staff') {
        $user = User::factory()->create(['email' => 'staff.crawler@example.test']);
        $user->assignRole('admin');
    } elseif ($persona === 'unverified_buyer') {
        $user = User::factory()->create(['email' => 'unverified.crawler@example.test']);
    } else {
        $user = User::factory()->create(['email' => "{$persona}.crawler@example.test"]);
        // 'untyped_company' = a legacy company row whose `type` was never set;
        // 'two_companies' = a member of a supplier AND a logistics company.
        $types = match ($persona) {
            'untyped_company' => [null],
            'two_companies' => [OrganisationType::Supplier, OrganisationType::Logistics],
            default => [OrganisationType::from($persona)],
        };

        foreach ($types as $i => $type) {
            $company = Company::factory()->create([
                'legal_name' => ucfirst($persona).' Crawler Sarl '.$i,
                'type' => $type,
                'status' => CompanyStatus::Verified,
            ]);
            $user->companies()->attach($company->getKey(), ['role' => 'owner', 'is_primary' => $i === 0]);
        }
    }

    $user->forceFill([
        'password' => Hash::make('crawler-pass-123'),
        'email_verified_at' => $persona === 'unverified_buyer' ? null : now(),
    ])->save();

    return $user;
}

/** @return list<string> internal paths found in the HTML */
function postLoginLinks(string $html, string $host): array
{
    if (trim($html) === '') {
        return [];
    }

    $dom = new DOMDocument;
    @$dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $paths = [];

    foreach ($dom->getElementsByTagName('a') as $a) {
        $href = trim($a->getAttribute('href'));

        if ($href === '' || str_starts_with($href, '#') || preg_match('/^(mailto:|tel:|javascript:|sms:)/i', $href)) {
            continue;
        }

        $parts = parse_url($href);

        if (isset($parts['host']) && $parts['host'] !== $host) {
            continue;
        }

        $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');

        if (preg_match('#/(logout|demo-login|downloads)\b#', $path)) {
            continue;
        }

        $paths[$path] = true;
    }

    return array_keys($paths);
}

it('crawls every post-login link and panel page without 404/500', function (string $persona) {
    $user = postLoginUser($persona);
    $host = parse_url(config('app.url'), PHP_URL_HOST) ?: 'localhost';

    // 1. Real login -> landing.
    $login = $this->post('/login', ['email' => $user->email, 'password' => 'crawler-pass-123']);
    $login->assertRedirect();
    $landing = parse_url($login->headers->get('Location'), PHP_URL_PATH);

    $failures = [];
    $allowed403 = postLoginAllowed403($persona);
    $check = function (string $path, string $source) use (&$failures, $allowed403): ?\Illuminate\Testing\TestResponse {
        $response = $this->get($path);
        $status = $response->getStatusCode();

        // Follow redirects (up to 5) and judge the final hop.
        $hops = 0;
        while ($response->isRedirection() && $hops++ < 5) {
            $target = parse_url($response->headers->get('Location'), PHP_URL_PATH) ?: '/';
            $q = parse_url($response->headers->get('Location'), PHP_URL_QUERY);
            $response = $this->get($target.($q ? '?'.$q : ''));
            $status = $response->getStatusCode();
        }

        if ($status === 403 && isset($allowed403[strtok($path, '?')])) {
            return $response;
        }

        if ($status >= 400) {
            $failures[$path] = "{$status} (linked from {$source})";
        }

        return $response;
    };

    // 2. Landing page + every link it renders, plus the public header nav.
    $pages = [$landing => 'landing', '/' => 'home'];
    $queue = [];

    foreach ($pages as $page => $label) {
        $response = $check($page, $label);

        if ($response !== null && $response->getStatusCode() === 200 && str_contains((string) $response->headers->get('Content-Type'), 'html')) {
            foreach (postLoginLinks($response->getContent(), $host) as $link) {
                $queue[$link] ??= $page;
            }
        }
    }

    foreach ($queue as $link => $source) {
        $check($link, $source);
    }

    $panelQueue = [];

    // 3. Filament panel pages this persona can reach.
    foreach (['exporter', 'admin'] as $panelId) {
        $panel = Filament::getPanel($panelId);

        if (! $user->canAccessPanel($panel)) {
            continue;
        }

        Filament::setCurrentPanel($panel);
        $this->actingAs($user);
        $urls = [];

        foreach ($panel->getResources() as $resource) {
            if ($resource::canAccess() && $resource::hasPage('index')) {
                $urls[$resource::getUrl('index', panel: $panelId)] = $resource;
            }

            if ($resource::canAccess() && $resource::hasPage('create') && $resource::canCreate()) {
                $urls[$resource::getUrl('create', panel: $panelId)] = $resource;
            }
        }

        foreach ($panel->getPages() as $page) {
            if ($page::canAccess()) {
                $urls[$page::getUrl(panel: $panelId)] = $page;
            }
        }

        foreach ($urls as $url => $source) {
            $path = parse_url($url, PHP_URL_PATH);
            $response = $check($path, "panel:{$panelId} ".class_basename($source));

            if ($response !== null && $response->getStatusCode() === 200) {
                foreach (postLoginLinks($response->getContent(), $host) as $link) {
                    $panelQueue[$link] ??= $path;
                }
            }
        }
    }

    // 4. One level deeper: links rendered inside the panel pages (record
    // edit/view links included). Note: a company's public /companies/{slug}
    // page is deliberately 404 until Company::publiclyVisible() holds, and no
    // dashboard/panel surface links to it, so it is not crawled directly.

    foreach ($panelQueue as $link => $source) {
        if (! isset($queue[$link])) {
            $check($link, $source);
        }
    }

    expect($failures)->toBe([], "Failing URLs for {$persona}: ".json_encode($failures, JSON_UNESCAPED_SLASHES));
})->with([
    'buyer', 'supplier', 'logistics', 'pending_supplier', 'processor', 'manufacturer',
    'artisan', 'retailer', 'carbon_developer', 'financier', 'training_provider', 'staff', 'unverified_buyer', 'untyped_company', 'two_companies',
]);
