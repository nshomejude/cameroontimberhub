<?php

use App\Features\DemoLoginsEnabled;
use App\Models\User;
use App\Notifications\Auth\ChangeEmailNotification;
use App\Services\DemoStateReset;
use App\Support\DemoPersonas;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Laravel\Pennant\Feature;

const PROTECTED_DEMO_PERSONAS = ['buyer', 'supplier', 'logistics', 'processor', 'carbon_developer', 'carbon_buyer', 'non_trading'];

function protectedDemoUser(string $persona): User
{
    return User::factory()->create([
        'email' => config("demo.personas.{$persona}.email"),
        'name' => config("demo.personas.{$persona}.name"),
        'password' => Hash::make('secret-pass-123'),
    ]);
}

function protectedBearer(User $user): string
{
    return $user->createToken('t', ['buyer'])->plainTextToken;
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Feature::activate(DemoLoginsEnabled::class);
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
});

it('covers exactly the whitelisted personas', function () {
    expect(array_keys(DemoPersonas::allowed()))->toEqualCanonicalizing(PROTECTED_DEMO_PERSONAS);
});

it('refuses API account deletion', function (string $p) {
    $u = protectedDemoUser($p);
    $this->withToken(protectedBearer($u))->deleteJson('/api/v1/auth/me', ['password' => 'secret-pass-123'])
        ->assertForbidden()->assertJsonPath('error.code', 'demo_account_protected');
    expect($u->fresh()->email)->toBe(config("demo.personas.{$p}.email"));
})->with(PROTECTED_DEMO_PERSONAS);

it('refuses web account deletion', function (string $p) {
    $u = protectedDemoUser($p);
    $this->actingAs($u)->post(route('account.destroy'), ['password' => 'secret-pass-123', 'confirm' => 1])
        ->assertSessionHasErrors('account');
    expect($u->fresh()->email)->toBe(config("demo.personas.{$p}.email"));
})->with(PROTECTED_DEMO_PERSONAS);

it('refuses email change request', function (string $p) {
    Notification::fake();
    $u = protectedDemoUser($p);
    $this->withToken(protectedBearer($u))->postJson('/api/v1/auth/me/email', ['email' => 'x@example.org', 'current_password' => 'secret-pass-123'])
        ->assertForbidden()->assertJsonPath('error.code', 'demo_account_protected');
    expect($u->fresh()->pending_email)->toBeNull();
    Notification::assertNothingSent();
})->with(PROTECTED_DEMO_PERSONAS);

it('refuses the email change confirmation for a demo user even with a valid link', function (string $p) {
    $u = protectedDemoUser($p);
    $u->forceFill(['pending_email' => 'x@example.org'])->save();
    $url = URL::temporarySignedRoute('account.email.confirm', now()->addHour(), ['id' => $u->id, 'hash' => sha1('x@example.org')]);
    $this->get($url)->assertForbidden();
    expect($u->fresh()->email)->toBe(config("demo.personas.{$p}.email"));
})->with(PROTECTED_DEMO_PERSONAS);

it('refuses API password change', function (string $p) {
    $u = protectedDemoUser($p);
    $this->withToken(protectedBearer($u))->postJson('/api/v1/auth/password', [
        'current_password' => 'secret-pass-123', 'password' => 'Brand-new-pass-99', 'password_confirmation' => 'Brand-new-pass-99',
    ])->assertForbidden()->assertJsonPath('error.code', 'demo_account_protected');
    expect(Hash::check('secret-pass-123', $u->fresh()->password))->toBeTrue();
})->with(PROTECTED_DEMO_PERSONAS);

it('refuses web password change', function (string $p) {
    $u = protectedDemoUser($p);
    $this->actingAs($u)->put(route('account.settings.password'), [
        'current_password' => 'secret-pass-123', 'password' => 'Brand-new-pass-99', 'password_confirmation' => 'Brand-new-pass-99',
    ])->assertSessionHasErrors();
    expect(Hash::check('secret-pass-123', $u->fresh()->password))->toBeTrue();
})->with(PROTECTED_DEMO_PERSONAS);

it('refuses to reset the password of a demo account even with a valid broker token', function (string $p) {
    $u = protectedDemoUser($p);
    $token = Password::createToken($u);
    $this->postJson('/api/v1/auth/reset-password', [
        'token' => $token, 'email' => $u->email, 'password' => 'Brand-new-pass-99', 'password_confirmation' => 'Brand-new-pass-99',
    ])->assertStatus(422);
    $this->post('/reset-password', [
        'token' => $token, 'email' => $u->email, 'password' => 'Brand-new-pass-99', 'password_confirmation' => 'Brand-new-pass-99',
    ])->assertSessionHasErrors('email');
    expect(Hash::check('secret-pass-123', $u->fresh()->password))->toBeTrue();
})->with(PROTECTED_DEMO_PERSONAS);

it('refuses 2FA enrolment and disabling over the API and web', function (string $p) {
    $u = protectedDemoUser($p);
    $t = protectedBearer($u);
    $this->withToken($t)->postJson('/api/v1/auth/two-factor/enable')->assertForbidden()->assertJsonPath('error.code', 'demo_account_protected');
    $this->withToken($t)->postJson('/api/v1/auth/two-factor/confirm', ['code' => '123456'])->assertForbidden();
    $this->withToken($t)->postJson('/api/v1/auth/two-factor/disable', ['password' => 'secret-pass-123'])->assertForbidden();
    $this->actingAs($u)->post(route('two-factor.enable'))->assertSessionHasErrors('account');
    expect($u->fresh()->two_factor_secret)->toBeNull();
})->with(PROTECTED_DEMO_PERSONAS);

it('lets a normal user do all of it', function () {
    Notification::fake();
    $u = User::factory()->create(['password' => Hash::make('secret-pass-123')]);
    $t = protectedBearer($u);

    $this->withToken($t)->postJson('/api/v1/auth/two-factor/enable')->assertOk();
    $this->withToken($t)->postJson('/api/v1/auth/me/email', ['email' => 'fresh@example.org', 'current_password' => 'secret-pass-123'])->assertStatus(202);
    Notification::assertSentOnDemand(ChangeEmailNotification::class);
    $this->withToken($t)->postJson('/api/v1/auth/password', [
        'current_password' => 'secret-pass-123', 'password' => 'Brand-new-pass-99', 'password_confirmation' => 'Brand-new-pass-99',
    ])->assertNoContent();
    $this->withToken($t)->deleteJson('/api/v1/auth/me', ['password' => 'Brand-new-pass-99'])->assertNoContent();
});

it('sends no reset link for a demo email but answers identically', function () {
    Notification::fake();
    $demo = protectedDemoUser('buyer');
    $normal = User::factory()->create();

    $a = $this->postJson('/api/v1/auth/forgot-password', ['email' => $demo->email]);
    $b = $this->postJson('/api/v1/auth/forgot-password', ['email' => $normal->email]);

    $a->assertOk();
    expect($a->json())->toBe($b->json());
    Notification::assertNotSentTo($demo, \App\Notifications\Auth\ResetPasswordNotification::class);
    Notification::assertSentTo($normal, \App\Notifications\Auth\ResetPasswordNotification::class);

    $this->post('/forgot-password', ['email' => $demo->email])->assertSessionHas('status');
    Notification::assertNotSentTo($demo, \App\Notifications\Auth\ResetPasswordNotification::class);
});

it('keeps both demo-login tokens valid after one logs out', function () {
    $this->seed(\Database\Seeders\DemoLoginSeeder::class);
    $one = $this->postJson('/api/v1/auth/demo-login/buyer')->assertOk()->json('data.token');
    $two = $this->postJson('/api/v1/auth/demo-login/buyer')->assertOk()->json('data.token');

    $this->withToken($one)->postJson('/api/v1/auth/logout')->assertNoContent();
    app('auth')->forgetGuards();

    $this->withToken($two)->getJson('/api/v1/auth/me')->assertOk();
    app('auth')->forgetGuards();
    $this->flushHeaders()->postJson('/api/v1/auth/demo-login/buyer')->assertOk();
    app('auth')->forgetGuards();
    $this->withToken($two)->getJson('/api/v1/auth/me')->assertOk();

    $before = \Laravel\Sanctum\PersonalAccessToken::count();
    (new DemoStateReset)->resetAll();
    expect(\Laravel\Sanctum\PersonalAccessToken::count())->toBe($before);
});

it('restores the persona name and clears profile fields on reset', function () {
    $u = protectedDemoUser('supplier');
    $u->forceFill([
        'name' => 'Hacked', 'job_title' => 'Boss', 'country' => 'FR', 'timezone' => 'Europe/Paris', 'bio' => 'owned', 'avatar_path' => 'avatars/x.png',
    ])->save();

    (new DemoStateReset)->resetUser($u);

    $f = $u->fresh();
    expect($f->name)->toBe(config('demo.personas.supplier.name'))
        ->and($f->job_title)->toBeNull()->and($f->country)->toBeNull()
        ->and($f->timezone)->toBeNull()->and($f->bio)->toBeNull()->and($f->avatar_path)->toBeNull();
});

it('schedules the daily demo reset', function () {
    $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($e) => str_contains((string) $e->command, 'demo:reset'));
    expect($events)->not->toBeEmpty();
});

it('sets a reviewer password interactively without leaking it', function () {
    $u = protectedDemoUser('buyer');
    $u->forceFill(['email_verified_at' => null, 'two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();

    $this->artisan('play:set-reviewer-passwords buyer')
        ->expectsQuestion('Password for buyer', 'Correct-horse-battery-1')
        ->expectsQuestion('Confirm password for buyer', 'Correct-horse-battery-1')
        ->expectsOutput("Password set for {$u->email}")
        ->doesntExpectOutputToContain('Correct-horse')
        ->assertSuccessful();

    $f = $u->fresh();
    expect(Hash::check('Correct-horse-battery-1', $f->password))->toBeTrue()
        ->and($f->email_verified_at)->not->toBeNull()
        ->and($f->two_factor_secret)->toBeNull();
    expect(json_encode(\Spatie\Activitylog\Models\Activity::all()->toArray()))->not->toContain('Correct-horse');
});

it('refuses mismatch, short, unknown and non-whitelisted passwords or personas', function () {
    $u = protectedDemoUser('buyer');
    $old = $u->password;

    $this->artisan('play:set-reviewer-passwords buyer')
        ->expectsQuestion('Password for buyer', 'Correct-horse-battery-1')
        ->expectsQuestion('Confirm password for buyer', 'Different-horse-battery-2')
        ->assertFailed();
    $this->artisan('play:set-reviewer-passwords buyer')
        ->expectsQuestion('Password for buyer', 'short')
        ->assertFailed();
    $this->artisan('play:set-reviewer-passwords nobody')->assertFailed();
    $this->artisan('play:set-reviewer-passwords retailer')->assertFailed();

    expect($u->fresh()->password)->toBe($old);
});

it('refuses non-interactive use', function () {
    protectedDemoUser('buyer');
    $this->artisan('play:set-reviewer-passwords', ['personas' => ['buyer'], '--no-interaction' => true])->assertFailed();
});

it('signs in with the reviewer password over the API and the web, and resets state', function () {
    $u = protectedDemoUser('buyer');
    $this->artisan('play:set-reviewer-passwords buyer')
        ->expectsQuestion('Password for buyer', 'Correct-horse-battery-1')
        ->expectsQuestion('Confirm password for buyer', 'Correct-horse-battery-1')->assertSuccessful();
    $u->forceFill(['locale' => 'zh_CN', 'name' => 'Hacked'])->save();

    $r = $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'Correct-horse-battery-1'])->assertOk();
    expect($r->json('data.token'))->not->toBeNull()->and($r->json('data.two_factor_required'))->toBeNull();
    expect($u->fresh()->locale)->toBe('en')->and($u->fresh()->name)->toBe(config('demo.personas.buyer.name'));

    $u->forceFill(['locale' => 'zh_CN'])->save();
    $this->post('/login', ['email' => $u->email, 'password' => 'Correct-horse-battery-1'])->assertRedirect();
    expect(auth()->check())->toBeTrue()->and($u->fresh()->locale)->toBe('en');
});

it('keeps the owner password through reseeds and demo:reset', function () {
    $this->seed(\Database\Seeders\DemoLoginSeeder::class);
    $u = User::where('email', config('demo.personas.buyer.email'))->firstOrFail();
    $u->forceFill(['password' => Hash::make('Owner-chosen-pass-1')])->save();

    $this->seed(\Database\Seeders\DemoLoginSeeder::class);
    $this->artisan('demo:reset')->assertSuccessful();
    $this->postJson('/api/v1/auth/demo-login/buyer')->assertOk();

    expect(Hash::check('Owner-chosen-pass-1', $u->fresh()->password))->toBeTrue();
});
