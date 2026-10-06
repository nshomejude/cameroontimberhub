<?php

use App\Models\Company;
use App\Models\Consent;
use App\Models\Favorite;
use App\Models\Rfq;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('requires authentication', function () {
    $this->getJson('/api/v1/auth/me/export')->assertUnauthorized();
});

it('exports only the caller own data in the data envelope, with no secrets', function () {
    $me = User::factory()->create(['name' => 'Alice Buyer', 'phone' => '+237611111111']);
    $other = User::factory()->create(['name' => 'Bob Stranger', 'email' => 'bob-private@example.com']);
    $me->forceFill(['two_factor_secret' => 'SECRETBASE32', 'two_factor_recovery_codes' => json_encode(['rc-1'])])->save();

    $company = Company::factory()->create(['legal_name' => 'My Co', 'trade_name' => 'My Co']);
    $company->users()->attach($me, ['role' => 'owner']);

    $mine = Rfq::factory()->create(['user_id' => $me->id, 'buyer_email' => $me->email, 'notes' => 'my own rfq note']);
    Rfq::factory()->create(['user_id' => $other->id, 'buyer_email' => $other->email, 'notes' => 'bob rfq note']);

    Favorite::create(['user_id' => $me->id, 'favoritable_type' => Company::class, 'favoritable_id' => $company->id]);
    Consent::create([
        'subject_type' => Rfq::class, 'subject_id' => $mine->id, 'purpose' => 'rfq_exporter_sharing',
        'granted_at' => now(),
    ]);

    $token = $me->createToken('mobile')->plainTextToken;

    $res = $this->withToken($token)->getJson('/api/v1/auth/me/export')->assertOk();

    $res->assertJsonStructure(['data' => [
        'exported_at', 'profile', 'companies', 'rfqs', 'quotes', 'orders', 'messages_sent',
        'favorites', 'follows', 'notifications', 'consents',
    ]]);
    $res->assertJsonPath('data.profile.email', $me->email);
    $res->assertJsonPath('data.profile.name', 'Alice Buyer');
    $res->assertJsonPath('data.companies.0.name', 'My Co');
    $res->assertJsonPath('data.companies.0.role', 'owner');
    expect($res->json('data.rfqs'))->toHaveCount(1)
        ->and($res->json('data.favorites'))->toHaveCount(1)
        ->and($res->json('data.consents'))->toHaveCount(1);

    $raw = $res->getContent();
    expect($raw)->not->toContain('bob-private@example.com')
        ->not->toContain('bob rfq note')
        ->not->toContain('SECRETBASE32')
        ->not->toContain('rc-1')
        ->not->toContain($token)
        ->not->toContain('two_factor_secret')
        ->not->toContain('"password"')
        ->not->toContain('remember_token');
});

it('sets a download disposition header', function () {
    $me = User::factory()->create();
    $this->actingAs($me, 'sanctum')->getJson('/api/v1/auth/me/export')
        ->assertOk()->assertHeader('Content-Disposition');
});

it('is throttled', function () {
    $me = User::factory()->create();
    foreach (range(1, 5) as $i) {
        $this->actingAs($me, 'sanctum')->getJson('/api/v1/auth/me/export')->assertOk();
    }
    $this->actingAs($me, 'sanctum')->getJson('/api/v1/auth/me/export')->assertStatus(429);
});

it('lets a web user download their export', function () {
    $me = User::factory()->create(['name' => 'Web Alice']);
    $this->actingAs($me)->get('/account/export')
        ->assertOk()->assertHeader('Content-Disposition');
});

it('redirects a guest away from the web export', function () {
    $this->get('/account/export')->assertRedirect();
});