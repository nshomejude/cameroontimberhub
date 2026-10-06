<?php

use App\Enums\CompanyStatus;
use App\Enums\DocumentStatus;
use App\Models\Company;
use App\Models\CompanyDocument;
use App\Models\CompanySuspensionRequest;
use App\Models\Product;
use App\Models\VerificationBadge;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/StaffAdminHelpers.php';

beforeEach(fn () => staffAdminSeed());

it('lists companies paginated and filtered by status without N+1', function () {
    $staff = staffAdminUser('admin');
    Company::factory()->count(3)->status(CompanyStatus::Pending)->create();
    Company::factory()->count(2)->status(CompanyStatus::Draft)->create();
    $withProducts = Company::factory()->status(CompanyStatus::Pending)->create();
    Product::factory()->count(2)->create(['company_id' => $withProducts->id]);

    $headers = staffAdminBearer($staff);

    $this->getJson('/api/v1/staff/companies?status=pending&per_page=2', $headers)
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 4)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonStructure(['data' => [['id', 'legal_name', 'status', 'products_count']], 'links' => ['next', 'prev']]);

    $this->getJson('/api/v1/staff/companies?status=draft', $headers)->assertOk()->assertJsonPath('meta.total', 2);
    $this->getJson('/api/v1/staff/companies?status=bogus', $headers)->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');

    // Query count is independent of the number of rows.
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->getJson('/api/v1/staff/companies?per_page=50', $headers)->assertOk();
    $few = count(DB::getQueryLog());

    Company::factory()->count(15)->status(CompanyStatus::Pending)->create();
    DB::flushQueryLog();
    $this->getJson('/api/v1/staff/companies?per_page=50', $headers)->assertOk();
    expect(count(DB::getQueryLog()))->toBe($few);
});

it('shows company detail with documents, products count, status, verification stage and badges', function () {
    $staff = staffAdminUser('verification_officer');
    $company = Company::factory()->verified()->create();
    $doc = CompanyDocument::factory()->create(['company_id' => $company->id, 'expiry_date' => '2030-01-31']);
    Product::factory()->count(3)->create(['company_id' => $company->id]);
    VerificationBadge::factory()->create(['company_id' => $company->id]);

    $this->getJson("/api/v1/staff/companies/{$company->id}", staffAdminBearer($staff))
        ->assertOk()
        ->assertJsonPath('data.id', $company->id)
        ->assertJsonPath('data.status', 'verified')
        ->assertJsonPath('data.products_count', 3)
        ->assertJsonPath('data.documents.0.id', $doc->id)
        ->assertJsonPath('data.documents.0.status', 'pending')
        ->assertJsonPath('data.documents.0.expiry', '2030-01-31')
        ->assertJsonStructure(['data' => ['verification_stage', 'badges', 'documents' => [['id', 'type', 'status', 'expiry']]]]);

    $this->getJson('/api/v1/staff/companies/999999', staffAdminBearer($staff))->assertNotFound();
});

it('approves a pending company and writes the activity log with the staff actor', function () {
    $staff = staffAdminUser('admin');
    $company = Company::factory()->status(CompanyStatus::Pending)->create();

    $this->postJson("/api/v1/staff/companies/{$company->id}/approve", [], staffAdminBearer($staff))
        ->assertOk()->assertJsonPath('data.status', 'verified');

    expect($company->fresh()->status)->toBe(CompanyStatus::Verified);
    $log = Activity::query()->where('log_name', 'company-status')->where('subject_id', $company->id)->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->causer_id)->toBe($staff->id)
        ->and($log->properties['to'])->toBe('verified');
});

it('rejects and returns to draft with a reason, logging it', function () {
    $staff = staffAdminUser('admin');
    $a = Company::factory()->status(CompanyStatus::Pending)->create();
    $b = Company::factory()->status(CompanyStatus::Pending)->create();
    $headers = staffAdminBearer($staff);

    $this->postJson("/api/v1/staff/companies/{$a->id}/reject", ['reason' => 'Documents are illegible.'], $headers)
        ->assertOk()->assertJsonPath('data.status', 'rejected');
    $this->postJson("/api/v1/staff/companies/{$b->id}/return-to-draft", ['reason' => 'Please complete your profile.'], $headers)
        ->assertOk()->assertJsonPath('data.status', 'draft');

    $log = Activity::query()->where('log_name', 'company-status')->where('subject_id', $a->id)->latest('id')->first();
    expect($log->causer_id)->toBe($staff->id)->and($log->properties['reason'])->toBe('Documents are illegible.');
});

it('requires a reason of minimum length for reject, return-to-draft, suspend and reinstate', function (string $action, CompanyStatus $from) {
    $staff = staffAdminUser('super_admin');
    $company = Company::factory()->status($from)->create();
    $headers = staffAdminBearer($staff);

    $this->postJson("/api/v1/staff/companies/{$company->id}/{$action}", [], $headers)
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['details' => ['reason']]]);
    $this->postJson("/api/v1/staff/companies/{$company->id}/{$action}", ['reason' => 'short'], $headers)
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['reason']]]);

    expect($company->fresh()->status)->toBe($from);
})->with([
    ['reject', CompanyStatus::Pending],
    ['return-to-draft', CompanyStatus::Pending],
    ['suspend', CompanyStatus::Verified],
    ['reinstate', CompanyStatus::Suspended],
]);

it('returns 422 invalid_transition for illegal company transitions', function (string $action, CompanyStatus $from) {
    $staff = staffAdminUser('super_admin');
    $company = Company::factory()->status($from)->create();

    $this->postJson("/api/v1/staff/companies/{$company->id}/{$action}", ['reason' => 'A sufficiently long reason.'], staffAdminBearer($staff))
        ->assertStatus(422)->assertJsonPath('error.code', 'invalid_transition');

    expect($company->fresh()->status)->toBe($from);
})->with([
    'approve a draft' => ['approve', CompanyStatus::Draft],
    'approve a verified' => ['approve', CompanyStatus::Verified],
    'reject a verified' => ['reject', CompanyStatus::Verified],
    'return a rejected' => ['return-to-draft', CompanyStatus::Rejected],
    'suspend a pending' => ['suspend', CompanyStatus::Pending],
    'reinstate a verified' => ['reinstate', CompanyStatus::Verified],
]);

it('suspend only records a two-person suspension request and a second staff member approves it', function () {
    $staff = staffAdminUser('super_admin');
    $company = Company::factory()->verified()->create();
    $headers = staffAdminBearer($staff);

    $this->postJson("/api/v1/staff/companies/{$company->id}/suspend", ['reason' => 'Suspected fraudulent export papers.'], $headers)
        ->assertStatus(202)
        ->assertJsonPath('suspension_request.status', 'pending')
        ->assertJsonPath('data.status', 'verified');

    expect($company->fresh()->status)->toBe(CompanyStatus::Verified);
    $request = CompanySuspensionRequest::query()->where('company_id', $company->id)->firstOrFail();
    expect($request->requested_by)->toBe($staff->id);
    expect(Activity::query()->where('event', 'suspension_requested')->where('subject_id', $company->id)->where('causer_id', $staff->id)->exists())->toBeTrue();

    // A second request while one is pending is refused.
    $this->postJson("/api/v1/staff/companies/{$company->id}/suspend", ['reason' => 'Suspected fraudulent export papers.'], $headers)
        ->assertStatus(422)->assertJsonPath('error.code', 'invalid_transition');
});

it('reinstates a suspended company with a reason and logs it', function () {
    $staff = staffAdminUser('super_admin');
    $company = Company::factory()->status(CompanyStatus::Suspended)->create();

    $this->postJson("/api/v1/staff/companies/{$company->id}/reinstate", ['reason' => 'Issue resolved with the supplier.'], staffAdminBearer($staff))
        ->assertOk()->assertJsonPath('data.status', 'verified');

    $log = Activity::query()->where('log_name', 'company-status')->where('subject_id', $company->id)->latest('id')->first();
    expect($log->causer_id)->toBe($staff->id)->and($log->properties['from'])->toBe('suspended');
});

it('does not let a role without companies.manage / companies.suspend change status', function () {
    // content_manager has companies.view only.
    $staff = staffAdminUser('content_manager');
    $company = Company::factory()->status(CompanyStatus::Pending)->create();

    $this->postJson("/api/v1/staff/companies/{$company->id}/approve", [], staffAdminBearer($staff))->assertForbidden();
    expect($company->fresh()->status)->toBe(CompanyStatus::Pending);

    // admin has companies.manage but NOT companies.suspend (same as the admin panel).
    $admin = staffAdminUser('admin');
    $verified = Company::factory()->verified()->create();
    $this->postJson("/api/v1/staff/companies/{$verified->id}/suspend", ['reason' => 'A sufficiently long reason.'], staffAdminBearer($admin))
        ->assertForbidden();
});
