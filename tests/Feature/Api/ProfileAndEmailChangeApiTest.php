<?php

use App\Models\User;
use App\Notifications\Auth\ChangeEmailNotification;
use App\Notifications\Auth\EmailChangedNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Notifications\AnonymousNotifiable;

function profileUser(array $attrs = []): User
{
    return User::factory()->create(array_merge(['password' => Hash::make('secret-pass-1')], $attrs));
}

function patchMe(User $u, array $data)
{
    return test()->actingAs($u, 'sanctum')->patchJson('/api/v1/auth/me', $data);
}

// ---- profile fields ----

it('sets and returns the four profile fields, normalising country and stripping bio tags', function () {
    $u = profileUser();

    patchMe($u, ['job_title' => 'Buyer', 'country' => 'cm', 'timezone' => 'Africa/Douala', 'bio' => '<b>Hi</b> there'])
        ->assertOk()
        ->assertJsonPath('data.job_title', 'Buyer')
        ->assertJsonPath('data.country', 'CM')
        ->assertJsonPath('data.timezone', 'Africa/Douala')
        ->assertJsonPath('data.bio', 'Hi there');
});

it('clears with null and leaves untouched when omitted', function () {
    $u = profileUser(['job_title' => 'X', 'country' => 'FR']);

    patchMe($u, ['name' => 'New'])->assertOk()->assertJsonPath('data.job_title', 'X');
    patchMe($u, ['job_title' => null])->assertOk()->assertJsonPath('data.job_title', null)->assertJsonPath('data.country', 'FR');
});

it('rejects invalid country, timezone and over-long values in the standard envelope', function () {
    $u = profileUser();

    patchMe($u, ['country' => 'ZZ', 'timezone' => 'Mars/Base', 'job_title' => str_repeat('a', 101), 'bio' => str_repeat('a', 1001)])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['country', 'timezone', 'job_title', 'bio'], 'error.details');
});

// ---- email change request ----

function postEmail(User $u, array $data)
{
    return test()->actingAs($u, 'sanctum')->postJson('/api/v1/auth/me/email', $data);
}

it('stores pending email, returns 202 and mails a link to the new address only', function () {
    Notification::fake();
    $u = profileUser(['email' => 'old@example.com']);

    postEmail($u, ['email' => 'New@Example.com', 'current_password' => 'secret-pass-1'])
        ->assertStatus(202)
        ->assertJsonPath('data.pending_email', 'new@example.com');

    expect($u->fresh()->pending_email)->toBe('new@example.com')
        ->and($u->fresh()->email)->toBe('old@example.com');
    Notification::assertSentOnDemand(ChangeEmailNotification::class, fn ($n, $channels, AnonymousNotifiable $r) => $r->routes['mail'] === 'new@example.com');
});

it('rejects a wrong current password with details.current_password', function () {
    Notification::fake();
    $u = profileUser();

    postEmail($u, ['email' => 'new@example.com', 'current_password' => 'nope'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('current_password', 'error.details');
    Notification::assertNothingSent();
});

it('rejects the same email as the current one', function () {
    $u = profileUser(['email' => 'me@example.com']);

    postEmail($u, ['email' => 'ME@example.com', 'current_password' => 'secret-pass-1'])
        ->assertStatus(422)->assertJsonValidationErrors('email', 'error.details');
});

it('does not reveal an existing account: 202, nothing stored or sent', function () {
    Notification::fake();
    User::factory()->create(['email' => 'taken@example.com']);
    $u = profileUser();

    postEmail($u, ['email' => 'TAKEN@example.com', 'current_password' => 'secret-pass-1'])->assertStatus(202);

    expect($u->fresh()->pending_email)->toBeNull();
    Notification::assertNothingSent();
});

it('requires authentication', function () {
    $this->postJson('/api/v1/auth/me/email', [])->assertStatus(401);
});

it('throttles at 5 per minute', function () {
    Notification::fake();
    $u = profileUser();

    foreach (range(1, 5) as $i) {
        postEmail($u, ['email' => "n{$i}@example.com", 'current_password' => 'secret-pass-1'])->assertStatus(202);
    }
    postEmail($u, ['email' => 'n6@example.com', 'current_password' => 'secret-pass-1'])->assertStatus(429);
});

// ---- confirmation ----

function confirmUrl(User $u, ?string $email = null, int $minutes = 60): string
{
    return URL::temporarySignedRoute('account.email.confirm', now()->addMinutes($minutes), [
        'id' => $u->id, 'hash' => sha1($email ?? $u->pending_email),
    ]);
}

it('swaps the email on a valid link, verifies, revokes other tokens and notifies the old address', function () {
    Notification::fake();
    $u = profileUser(['email' => 'old@example.com', 'email_verified_at' => null]);
    $keep = $u->createToken('current')->accessToken;
    $u->createToken('other');

    $this->actingAs($u, 'sanctum')->postJson('/api/v1/auth/me/email', ['email' => 'new@example.com', 'current_password' => 'secret-pass-1'])->assertStatus(202);
    $u->refresh();
    // Simulate the app session token being remembered at request time.
    Illuminate\Support\Facades\Cache::put(App\Http\Controllers\Public\EmailChangeController::keepTokenKey($u->id), $keep->id, now()->addHour());

    $this->withoutVite()->get(confirmUrl($u))->assertOk();

    $u->refresh();
    expect($u->email)->toBe('new@example.com')
        ->and($u->email_verified_at)->not->toBeNull()
        ->and($u->pending_email)->toBeNull()
        ->and($u->tokens()->pluck('id')->all())->toBe([$keep->id]);
    Notification::assertSentOnDemand(EmailChangedNotification::class, fn ($n, $c, AnonymousNotifiable $r) => $r->routes['mail'] === 'old@example.com');
});

it('rejects an expired link', function () {
    $u = profileUser(['pending_email' => 'new@example.com']);
    $url = confirmUrl($u, null, 60);
    $this->travel(2)->hours();

    $this->withoutVite()->get($url)->assertStatus(403);
    expect($u->fresh()->pending_email)->toBe('new@example.com');
});

it('rejects a tampered signature and a stale hash', function () {
    $u = profileUser(['pending_email' => 'new@example.com']);

    $this->withoutVite()->get(confirmUrl($u).'x')->assertStatus(403);
    $this->withoutVite()->get(confirmUrl($u, 'other@example.com'))->assertStatus(410);
    expect($u->fresh()->email)->not->toBe('new@example.com');
});

it('refuses the swap if the address was taken in the meantime', function () {
    $u = profileUser(['pending_email' => 'new@example.com']);
    User::factory()->create(['email' => 'new@example.com']);

    $this->withoutVite()->get(confirmUrl($u))->assertStatus(410);
    expect($u->fresh()->pending_email)->toBeNull();
});

it('cannot be replayed once used', function () {
    Notification::fake();
    $u = profileUser(['pending_email' => 'new@example.com']);
    $url = confirmUrl($u);

    $this->withoutVite()->get($url)->assertOk();
    $this->withoutVite()->get($url)->assertStatus(410);
});
