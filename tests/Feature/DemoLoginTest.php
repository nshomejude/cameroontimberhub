<?php

use App\Features\DemoLoginsEnabled;
use App\Models\User;
use Database\Seeders\DemoLoginSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Pennant\Feature;

/**
 * The demo-login feature signs a visitor in without a password, so every test
 * here is really about the blast radius: the kill switch must close both the
 * UI and the route, the persona must never be attacker-controlled, and a GET
 * must never authenticate anyone.
 */
beforeEach(function () {
    Feature::activate(DemoLoginsEnabled::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(DemoLoginSeeder::class);
});

it('signs in each persona and lands it on the right home screen', function (string $persona, string $target) {
    $this->post(route('demo.login', $persona))->assertRedirect($target);

    expect(auth()->check())->toBeTrue()
        ->and(auth()->user()->email)->toBe(config("demo.personas.{$persona}.email"));
})->with([
    'buyer' => ['buyer', '/account'],
    'supplier' => ['supplier', '/dashboard'],
]);

it('lets every whitelisted persona sign in on the web without a 404', function () {
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

    foreach (array_keys(\App\Support\DemoPersonas::allowed()) as $persona) {
        auth()->logout();

        $response = $this->post(route('demo.login', $persona));

        expect($response->getStatusCode())->toBe(302, "persona {$persona} did not redirect");
        expect(auth()->check())->toBeTrue("persona {$persona} was not signed in")
            ->and(auth()->user()->email)->toBe(config("demo.personas.{$persona}.email"));

        $landing = $response->headers->get('Location');
        $this->followingRedirects()->get($landing)->assertSuccessful();
    }
});

it('gives the demo supplier a company and the demo buyer none', function () {
    $supplier = User::where('email', config('demo.personas.supplier.email'))->firstOrFail();
    $buyer = User::where('email', config('demo.personas.buyer.email'))->firstOrFail();

    expect($supplier->companies()->exists())->toBeTrue()
        ->and($buyer->companies()->exists())->toBeFalse();
});

it('logs the demo admin in and lands it on a working /admin dashboard', function () {
    $this->post('/demo-login/admin')->assertStatus(302)->assertRedirect('/admin');

    expect(auth()->check())->toBeTrue()
        ->and(auth()->user()->email)->toBe('demo.admin@cameroontimberhub.com');

    $this->get('/admin')->assertOk();
});

it('gives the demo admin the real super_admin role and confirmed 2FA', function () {
    $admin = User::where('email', 'demo.admin@cameroontimberhub.com')->firstOrFail();

    expect($admin->hasRole('super_admin'))->toBeTrue()
        ->and($admin->isStaff())->toBeTrue()
        ->and($admin->hasTwoFactorEnabled())->toBeTrue();
});

it('self-heals the demo admin role, 2FA and locale on login', function () {
    $admin = User::where('email', 'demo.admin@cameroontimberhub.com')->firstOrFail();
    $admin->removeRole('super_admin');
    $admin->disableTwoFactor();
    $admin->forceFill(['locale' => 'zh_CN'])->save();

    $this->post('/demo-login/admin')->assertRedirect('/admin');

    $admin->refresh();
    expect($admin->hasRole('super_admin'))->toBeTrue()
        ->and($admin->hasTwoFactorEnabled())->toBeTrue()
        ->and($admin->locale)->toBe('en');
});

it('does not touch non-persona users when resetting', function () {
    $real = User::factory()->create(['locale' => 'fr']);

    expect(app(\App\Services\DemoStateReset::class)->resetUser($real))->toBeFalse();
    expect($real->fresh()->locale)->toBe('fr')->and($real->fresh()->hasTwoFactorEnabled())->toBeFalse();
});

it('still 404s a non-whitelisted persona key', function () {
    $this->post('/demo-login/pending_supplier')->assertNotFound();
    expect(auth()->check())->toBeFalse();
});

/* ------------------------------------------------------------- kill switch */

it('hides the buttons and refuses the route when disabled', function () {
    Feature::deactivate(DemoLoginsEnabled::class);

    // The UI is hidden...
    $this->get('/login')->assertOk()->assertDontSee('Explore a demo account');

    // ...but hiding a control is not the boundary: the route itself refuses.
    $this->post(route('demo.login', 'admin'))->assertNotFound();
    $this->post(route('demo.login', 'buyer'))->assertNotFound();

    expect(auth()->check())->toBeFalse();
});

it('renders the buttons when enabled', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('Explore a demo account')
        ->assertSee('Demo Buyer')
        ->assertSee('Demo Supplier')
        ->assertSee('Demo Admin');
});

/* ------------------------------------------------------- abuse resistance */

it('rejects a persona outside the allow-list', function (string $persona) {
    $this->post('/demo-login/'.$persona)->assertNotFound();

    expect(auth()->check())->toBeFalse();
})->with([
    'an email' => ['admin@cameroontimberhub.test'],
    'traversal' => ['..%2Fadmin'],
    'unknown' => ['superuser'],
    'configured but not whitelisted' => ['manufacturer'],
]);

it('never authenticates on a GET', function () {
    // A GET would let a plain link, a prefetch or a crawler log someone in.
    $this->get('/demo-login/admin')->assertMethodNotAllowed();

    expect(auth()->check())->toBeFalse();
});

it('regenerates the session on demo login', function () {
    $this->get('/login');
    $before = session()->getId();

    $this->post(route('demo.login', 'buyer'));

    expect(session()->getId())->not->toBe($before);
});

it('never exposes a demo password', function () {
    $response = $this->get('/login')->assertOk();

    // The seeded accounts carry strong random passwords; nothing should print
    // one, and no field should be pre-filled with credentials.
    $user = User::where('email', config('demo.personas.buyer.email'))->firstOrFail();

    expect($response->getContent())->not->toContain($user->password);
});

it('rate limits demo logins', function () {
    foreach (range(1, 6) as $ignored) {
        $this->post(route('demo.login', 'buyer'));
        auth()->logout();
    }

    $this->post(route('demo.login', 'buyer'))->assertStatus(429);
});

/* ------------------------------------------------------------- idempotency */

it('seeds exactly one account per persona when run twice', function () {
    $this->seed(DemoLoginSeeder::class);

    foreach (array_keys(config('demo.personas')) as $persona) {
        expect(User::where('email', config("demo.personas.{$persona}.email"))->count())->toBe(1);
    }
});
