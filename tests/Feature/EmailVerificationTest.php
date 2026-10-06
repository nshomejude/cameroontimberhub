<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Database\Seeders\RolesAndPermissionsSeeder;

function evPayload(array $over = []): array
{
    return array_merge([
        'account_type' => 'buyer',
        'name' => 'Ada Buyer',
        'email' => 'ada@example.com',
        'password' => 'Str0ng!Passw0rd#1',
        'password_confirmation' => 'Str0ng!Passw0rd#1',
        'terms' => '1',
    ], $over);
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('sends the verification notification on web registration', function () {
    Notification::fake();

    $this->post('/register', evPayload())->assertRedirect();

    $user = User::where('email', 'ada@example.com')->firstOrFail();
    expect($user->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('sends the verification notification on API registration', function () {
    Notification::fake();

    $this->postJson('/api/v1/auth/register', evPayload())->assertCreated();

    Notification::assertSentTo(User::where('email', 'ada@example.com')->first(), VerifyEmail::class);
});

it('does not fail registration when the mail transport throws', function () {
    Notification::shouldReceive('send')->andThrow(new RuntimeException('smtp down'));

    $this->postJson('/api/v1/auth/register', evPayload())->assertCreated();
});

it('verifies via the signed web link and rejects an unsigned or foreign one', function () {
    $user = User::factory()->unverified()->create();
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ]);

    $this->actingAs($user)->get('/email/verify/'.$user->id.'/'.sha1($user->email))->assertForbidden();

    $other = User::factory()->unverified()->create();
    $foreign = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $other->id, 'hash' => sha1($other->email),
    ]);
    $this->actingAs($user)->get($foreign)->assertForbidden();
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();

    $this->actingAs($user)->get($url)->assertRedirect();
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('shows the branded notice and resends with a throttle', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get(route('verification.notice'))->assertOk()->assertSee('Verify your email address');
    $this->actingAs($user)->post(route('verification.send'))->assertSessionHas('status');
    Notification::assertSentTo($user, VerifyEmail::class);

    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($user)->post(route('verification.send'));
    }
    $this->actingAs($user)->post(route('verification.send'))->assertStatus(429);
});

it('redirects an unverified web user to the notice on a trade action', function () {
    $user = User::factory()->unverified()->create();
    $user->assignRole('buyer');

    $this->actingAs($user)->post(route('account.messages.start'), [])->assertRedirect(route('verification.notice'));
});

it('blocks unverified API trade actions with the email_unverified envelope', function () {
    $user = User::factory()->unverified()->create();
    $user->assignRole('buyer');
    $this->actingAs($user, 'sanctum');

    $res = $this->postJson('/api/v1/rfqs', []);
    $res->assertStatus(403)->assertJsonPath('error.code', 'email_unverified')
        ->assertJsonStructure(['error' => ['code', 'message', 'request_id']]);
});

it('lets a verified API user past the gate', function () {
    $user = User::factory()->create();
    $user->assignRole('buyer');
    $this->actingAs($user, 'sanctum');

    // Passes the gate and then fails validation, not 403.
    $this->postJson('/api/v1/rfqs', [])->assertStatus(422);
});

it('exempts platform staff from the gate', function () {
    $user = User::factory()->unverified()->create();
    $user->assignRole('admin');
    $this->actingAs($user, 'sanctum');

    $this->postJson('/api/v1/company/verification/submit', [])->assertStatus(403)
        ->assertJsonPath('error.code', fn ($c) => $c !== 'email_unverified');
});

it('resends and verifies over the API using the envelope', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $this->postJson('/api/v1/auth/email/verification-notification')->assertUnauthorized();

    $this->actingAs($user, 'sanctum');
    $this->postJson('/api/v1/auth/email/verification-notification')
        ->assertStatus(202)->assertJsonPath('data.sent', true);
    Notification::assertSentTo($user, VerifyEmail::class);

    $this->getJson('/api/v1/auth/email/verify/'.$user->id.'/'.sha1($user->email))->assertStatus(403);

    $url = URL::temporarySignedRoute('api.v1.auth.email.verify', now()->addHour(), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ]);
    $this->getJson($url)->assertOk()->assertJsonPath('data.verified', true);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('backfills existing users only before the cutoff and is idempotent', function () {
    $old = User::factory()->unverified()->create(['created_at' => now()->subDays(3)]);
    $new = User::factory()->unverified()->create(['created_at' => now()->addDay()]);

    $this->artisan('users:backfill-email-verified', ['--before' => now()->toDateTimeString()])->assertSuccessful();

    expect($old->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and($new->fresh()->hasVerifiedEmail())->toBeFalse();
});
