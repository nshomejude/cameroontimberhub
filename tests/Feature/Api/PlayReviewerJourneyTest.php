<?php

use App\Features\DemoLoginsEnabled;
use App\Support\DemoPersonas;
use Database\Seeders\DemoLoginSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Pennant\Feature;

/**
 * Google Play "App access" review: a reviewer taps one demo persona and must
 * land in a fully populated app, with no credential/OTP/verification gate.
 * Every failing message names the persona + endpoint.
 */
beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Feature::activate(DemoLoginsEnabled::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(DemoLoginSeeder::class);
});

/** [endpoint, mustBeNonEmpty] per persona. */
function reviewerEndpoints(string $persona): array
{
    $common = [['conversations', true], ['notifications', true]];

    return match ($persona) {
        'buyer' => [['conversations', true], ['orders', true], ['rfqs', true], ['favorites?type=product', true], ['notifications', true]],
        'supplier' => [['supplier/products', true], ['supplier/orders', true], ['supplier/rfq-board', true], ['supplier/rfqs', false], ['supplier/quotes', false], ['supplier/shipments', false], ['company', false], ['company/documents', true], ['supplier/capacities', true], ...$common],
        'logistics' => [['supplier/shipments', true], ['supplier/fleet/vehicles', true], ['supplier/fleet/drivers', true], ...$common],
        'processor' => [['transformation/requests', true], ...$common],
        'carbon_developer' => [['company/carbon-projects', true], ['notifications', true]],
        'non_trading' => [['company', false], ['notifications', true]],
        default => [['notifications', true]],
    };
}

function reviewerLogin($t, string $persona): string
{
    Feature::activate(DemoLoginsEnabled::class);
    // Sanctum caches the resolved user on the guard within one test; a second
    // persona in the same test must authenticate from its own token.
    app('auth')->forgetGuards();
    $r = $t->postJson("/api/v1/auth/demo-login/{$persona}");
    expect($r->status())->toBe(200, "[{$persona}] demo-login: ".$r->getContent());
    $token = $r->json('data.token');
    expect($token)->toBeString("[{$persona}] no token");
    expect($r->json('error') ?? $r->json('code'))->not->toBe('email_unverified');
    expect($r->json('data.two_factor_required') ?? false)->toBeFalsy("[{$persona}] 2FA gate");

    $t->flushHeaders();
    app('auth')->forgetGuards();

    return $token;
}

function assertNoLeak(string $label, string $body): void
{
    foreach (['Stack trace', '#0 ', 'vendor/laravel', 'vendor\\laravel', 'C:\\laragon', '/var/www', 'Illuminate\\'] as $needle) {
        expect(str_contains($body, $needle))->toBeFalse("[{$label}] leaks '{$needle}'");
    }
}

it('gives every whitelisted persona a populated, ungated journey', function (string $persona) {
    $token = reviewerLogin($this, $persona);

    $me = $this->withToken($token)->getJson('/api/v1/auth/me');
    expect($me->status())->toBe(200, "[{$persona}] auth/me: ".$me->getContent());
    assertNoLeak("{$persona} auth/me", $me->getContent());

    $dash = $this->withToken($token)->getJson('/api/v1/dashboard');
    expect($dash->status())->toBe(200, "[{$persona}] dashboard: ".$dash->getContent());
    assertNoLeak("{$persona} dashboard", $dash->getContent());

    $problems = [];
    foreach (reviewerEndpoints($persona) as [$path, $nonEmpty]) {
        $r = $this->withToken($token)->getJson('/api/v1/'.$path);
        if ($r->status() !== 200) {
            $problems[] = "[{$persona}] GET {$path} non-200 ({$r->status()}): ".substr($r->getContent(), 0, 200);

            continue;
        }
        assertNoLeak("{$persona} {$path}", $r->getContent());
        $data = $r->json('data');
        if ($nonEmpty && ! (is_array($data) && count($data) > 0)) {
            $problems[] = "[{$persona}] GET {$path} is EMPTY";
        }
    }
    expect($problems)->toBe([], implode("\n", $problems));
})->with(['buyer', 'supplier', 'processor', 'logistics', 'carbon_developer', 'carbon_buyer', 'non_trading']);

it('covers exactly the whitelisted personas', function () {
    expect(array_keys(DemoPersonas::allowed()))->toEqualCanonicalizing(['buyer', 'supplier', 'processor', 'logistics', 'carbon_developer', 'carbon_buyer', 'non_trading']);
});

it('keeps /auth/me coherent per persona', function () {
    $me = $this->withToken(reviewerLogin($this, 'carbon_buyer'))->getJson('/api/v1/auth/me')->assertOk()->json('data');
    expect($me['account_type'] ?? null)->toBe('carbon_buyer')
        ->and($me['company'] ?? null)->toBeNull('[carbon_buyer] should have no company');

    $me = $this->withToken(reviewerLogin($this, 'non_trading'))->getJson('/api/v1/auth/me')->assertOk()->json('data');
    expect(json_encode($me))->toContain('training_provider');

    $me = $this->withToken(reviewerLogin($this, 'logistics'))->getJson('/api/v1/auth/me')->assertOk()->json('data');
    expect(json_encode($me))->toContain('logistics');

    $me = $this->withToken(reviewerLogin($this, 'supplier'))->getJson('/api/v1/auth/me')->assertOk()->json('data');
    expect(json_encode($me))->toContain('supplier');
});

it('shows the supplier a conversation with messages', function () {
    $token = reviewerLogin($this, 'supplier');
    $list = $this->withToken($token)->getJson('/api/v1/conversations')->assertOk()->json('data');
    expect($list)->not->toBeEmpty('[supplier] no conversation');
    $id = $list[0]['id'];
    $msgs = $this->withToken($token)->getJson("/api/v1/conversations/{$id}/messages")->assertOk()->json('data');
    expect($msgs)->not->toBeEmpty('[supplier] conversation has no messages');
});

it('serves the first-launch public endpoints without auth', function (string $path) {
    $r = $this->getJson('/api/v1/'.$path);
    expect($r->status())->toBe(200, "[public] GET {$path}: ".substr($r->getContent(), 0, 300));
    assertNoLeak("public {$path}", $r->getContent());
})->with(['products', 'suppliers', 'species', 'search?q=teak', 'auth/demo-personas', 'carbon-projects']);

it('does not duplicate the reviewer fixtures when the seeder re-runs', function () {
    $count = fn () => [
        \Illuminate\Notifications\DatabaseNotification::count(),
        \App\Models\TransformationRequest::count(),
        \App\Models\Conversation::count(),
        \App\Models\Message::count(),
    ];
    $before = $count();
    $this->seed(DemoLoginSeeder::class);

    expect($count())->toBe($before);
});
