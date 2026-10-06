<?php

/*
 * Access matrix for EVERY staff admin endpoint: 401 without a token, 403
 * `staff_only` for buyer/supplier tokens, 403 `two_factor_enrollment_required`
 * for staff without confirmed 2FA, 403 `permission_denied` for staff without
 * the endpoint's permission. One request per case (fresh app + user) so the
 * api-decision throttle never interferes.
 */

use App\Models\User;

require_once __DIR__.'/StaffAdminHelpers.php';

beforeEach(fn () => staffAdminSeed());

it('refuses unauthenticated requests with 401', function (string $method, string $uri, array $payload) {
    $this->json($method, $uri, $payload)->assertUnauthorized();
})->with(fn () => staffAdminEndpoints());

it('refuses buyer tokens', function (string $method, string $uri, array $payload) {
    $user = User::factory()->create();
    $user->assignRole('buyer');

    $this->json($method, $uri, $payload, staffAdminBearer($user))
        ->assertForbidden()->assertJsonPath('error.code', 'staff_only');
})->with(fn () => staffAdminEndpoints());

it('refuses supplier tokens', function (string $method, string $uri, array $payload) {
    $user = User::factory()->create();
    $user->assignRole('supplier');

    $this->json($method, $uri, $payload, staffAdminBearer($user))
        ->assertForbidden()->assertJsonPath('error.code', 'staff_only');
})->with(fn () => staffAdminEndpoints());

it('refuses staff without confirmed 2FA', function (string $method, string $uri, array $payload) {
    $staff = staffAdminUser('super_admin', with2fa: false);

    $this->json($method, $uri, $payload, staffAdminBearer($staff))
        ->assertForbidden()->assertJsonPath('error.code', 'two_factor_enrollment_required');
})->with(fn () => staffAdminEndpoints());

it('refuses staff without the endpoint permission', function (string $method, string $uri, array $payload) {
    // support_officer holds only support.manage.
    $staff = staffAdminUser('support_officer');

    $this->json($method, $uri, $payload, staffAdminBearer($staff))
        ->assertForbidden()->assertJsonPath('error.code', 'permission_denied');
})->with(fn () => array_diff_key(staffAdminEndpoints(), ['dashboard' => true]));
