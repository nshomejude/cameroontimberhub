<?php

/*
 * Shared helpers for the staff admin API tests. Real Sanctum bearer tokens
 * (createToken) are used on purpose: Sanctum::actingAs breaks the api-key
 * limiter in this repo's tests.
 */

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

function staffAdminSeed(): void
{
    test()->seed(RolesAndPermissionsSeeder::class);
    config(['auth.require_staff_2fa' => true]);
}

/** Staff user with the given role and (by default) confirmed 2FA. */
function staffAdminUser(string $role = 'admin', bool $with2fa = true): User
{
    $u = User::factory()->create();
    $u->assignRole($role);

    if ($with2fa) {
        $u->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()])->save();
    }

    return $u->fresh();
}

function staffAdminBearer(User $user): array
{
    return ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
}

/** @return array<string, array{0: string, 1: string, 2: array<string, mixed>}> method, uri, payload */
function staffAdminEndpoints(): array
{
    $reason = ['reason' => 'A sufficiently long reason.'];

    return [
        'dashboard' => ['GET', '/api/v1/staff/dashboard', []],
        'companies index' => ['GET', '/api/v1/staff/companies', []],
        'companies show' => ['GET', '/api/v1/staff/companies/1', []],
        'companies approve' => ['POST', '/api/v1/staff/companies/1/approve', []],
        'companies reject' => ['POST', '/api/v1/staff/companies/1/reject', $reason],
        'companies return' => ['POST', '/api/v1/staff/companies/1/return-to-draft', $reason],
        'companies suspend' => ['POST', '/api/v1/staff/companies/1/suspend', $reason],
        'companies reinstate' => ['POST', '/api/v1/staff/companies/1/reinstate', $reason],
        'documents index' => ['GET', '/api/v1/staff/documents', []],
        'documents download' => ['GET', '/api/v1/staff/documents/1/download', []],
        'documents approve' => ['POST', '/api/v1/staff/documents/1/approve', []],
        'documents reject' => ['POST', '/api/v1/staff/documents/1/reject', $reason],
        'documents correction' => ['POST', '/api/v1/staff/documents/1/needs-correction', $reason],
        'reports index' => ['GET', '/api/v1/staff/moderation/reports', []],
        'reports show' => ['GET', '/api/v1/staff/moderation/reports/1', []],
        'reports dismiss' => ['POST', '/api/v1/staff/moderation/reports/1/dismiss', []],
        'reports action' => ['POST', '/api/v1/staff/moderation/reports/1/action', ['resolution' => 'other', 'note' => 'A sufficiently long note.']],
        'moderation products' => ['GET', '/api/v1/staff/moderation/products', []],
        'moderation inquiries' => ['GET', '/api/v1/staff/moderation/inquiries', []],
        'moderation rfqs' => ['GET', '/api/v1/staff/moderation/rfqs', []],
        'inquiry approve' => ['POST', '/api/v1/staff/moderation/inquiries/1/approve', []],
        'inquiry reject' => ['POST', '/api/v1/staff/moderation/inquiries/1/reject', $reason],
        'inquiry spam' => ['POST', '/api/v1/staff/moderation/inquiries/1/spam', []],
        'rfq approve' => ['POST', '/api/v1/staff/moderation/rfqs/1/approve', []],
        'rfq reject' => ['POST', '/api/v1/staff/moderation/rfqs/1/reject', $reason],
        'rfq spam' => ['POST', '/api/v1/staff/moderation/rfqs/1/spam', []],
        'product publish' => ['POST', '/api/v1/staff/moderation/products/1/publish', []],
        'product unpublish' => ['POST', '/api/v1/staff/moderation/products/1/unpublish', []],
    ];
}
