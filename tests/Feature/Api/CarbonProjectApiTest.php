<?php

use App\Enums\CarbonRegistryStatus;
use App\Enums\CompanyStatus;
use App\Enums\OrganisationType;
use App\Models\CarbonProject;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['timber.signup.carbon_enabled' => true]);
});

function carbonDev(OrganisationType $type = OrganisationType::CarbonDeveloper): array
{
    $company = Company::factory()->publiclyVisible()->create(['type' => $type]);
    $user = User::factory()->create();
    $company->users()->attach($user, ['role' => 'owner']);

    return [$user, $company, $user->createToken('t')->plainTextToken];
}

function carbonPayload(array $o = []): array
{
    return array_merge([
        'name' => 'Ebo reforestation',
        'project_type' => 'reforestation',
        'status' => 'draft',
        'region' => 'Littoral',
        'area_hectares' => 1200.5,
        'estimated_credits_per_year' => 5000,
        'description' => 'Community-led.',
    ], $o);
}

const SQUARE = ['type' => 'Polygon', 'coordinates' => [[[9.0, 4.0], [9.1, 4.0], [9.1, 4.1], [9.0, 4.1], [9.0, 4.0]]]];

/* ------------------------------------------------------------ access */

it('requires authentication', function () {
    $this->getJson('/api/v1/company/carbon-projects')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
    $this->postJson('/api/v1/company/carbon-projects', carbonPayload())->assertUnauthorized();
});

it('rejects a company that is not a carbon developer', function () {
    [, , $token] = carbonDev(OrganisationType::Supplier);
    $h = ['Authorization' => "Bearer $token"];

    $this->getJson('/api/v1/company/carbon-projects', $h)->assertForbidden()->assertJsonPath('error.code', 'forbidden');
    $this->postJson('/api/v1/company/carbon-projects', carbonPayload(), $h)->assertForbidden();
});

it('allows a user holding the carbon_developer role', function () {
    [$user, , $token] = carbonDev(OrganisationType::Supplier);
    $user->assignRole('carbon_developer');

    $this->getJson('/api/v1/company/carbon-projects', ['Authorization' => "Bearer $token"])->assertOk();
});

it('gates only creation behind carbon_enabled', function () {
    [, $company, $token] = carbonDev();
    $h = ['Authorization' => "Bearer $token"];
    $existing = CarbonProject::factory()->for($company)->create();
    config(['timber.signup.carbon_enabled' => false]);

    $this->postJson('/api/v1/company/carbon-projects', carbonPayload(), $h)
        ->assertForbidden()->assertJsonPath('error.code', 'carbon_disabled');
    expect(CarbonProject::count())->toBe(1);

    $this->getJson('/api/v1/company/carbon-projects', $h)->assertOk()->assertJsonCount(1, 'data');
    $this->patchJson("/api/v1/company/carbon-projects/{$existing->id}", ['name' => 'Renamed'], $h)->assertOk();
    $this->postJson("/api/v1/company/carbon-projects/{$existing->id}/submit", [], $h)->assertOk();
    $this->deleteJson("/api/v1/company/carbon-projects/{$existing->id}", [], $h)->assertNoContent();
});

it('returns 404 for another company project', function () {
    [, , $token] = carbonDev();
    [, $otherCompany] = carbonDev();
    $theirs = CarbonProject::factory()->for($otherCompany)->create();
    $h = ['Authorization' => "Bearer $token"];

    $this->getJson("/api/v1/company/carbon-projects/{$theirs->id}", $h)->assertNotFound();
    $this->patchJson("/api/v1/company/carbon-projects/{$theirs->id}", ['name' => 'x'], $h)->assertNotFound();
    $this->deleteJson("/api/v1/company/carbon-projects/{$theirs->id}", [], $h)->assertNotFound();
    $this->postJson("/api/v1/company/carbon-projects/{$theirs->id}/submit", [], $h)->assertNotFound();
    expect($theirs->fresh()->registry_status)->toBe(CarbonRegistryStatus::Draft);
});

/* --------------------------------------------------------- validation */

it('validates create input', function () {
    [, , $token] = carbonDev();
    $h = ['Authorization' => "Bearer $token"];

    $this->postJson('/api/v1/company/carbon-projects', [], $h)
        ->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonValidationErrors(['name', 'project_type', 'status'], 'error.details');

    $this->postJson('/api/v1/company/carbon-projects', carbonPayload([
        'project_type' => 'mining', 'status' => 'bogus', 'area_hectares' => -1,
        'estimated_credits_per_year' => 'abc', 'boundary' => ['type' => 'Point'],
    ]), $h)->assertUnprocessable()
        ->assertJsonValidationErrors(['project_type', 'status', 'area_hectares', 'estimated_credits_per_year', 'boundary'], 'error.details');
});

/* ------------------------------------------------------------- CRUD */

it('creates a project scoped to the company, in draft, without leaking the token', function () {
    [, $company, $token] = carbonDev();

    $res = $this->postJson('/api/v1/company/carbon-projects', carbonPayload(['boundary' => SQUARE]), ['Authorization' => "Bearer $token"])
        ->assertOk()
        ->assertJsonPath('data.registry_status.value', 'draft')
        ->assertJsonPath('data.can_submit', true)
        ->assertJsonPath('data.boundary.type', 'Polygon');

    expect($res->json('data.public_id'))->toStartWith('CTH-CARB-')
        ->and($res->json('data'))->not->toHaveKey('verification_token')
        ->and($res->json('data'))->not->toHaveKey('company_id');
    expect(CarbonProject::first()->company_id)->toBe($company->id);
});

it('lists own projects only, paginated', function () {
    [, $company, $token] = carbonDev();
    [, $other] = carbonDev();
    CarbonProject::factory()->for($company)->count(3)->create();
    CarbonProject::factory()->for($other)->count(2)->create();

    $this->getJson('/api/v1/company/carbon-projects', ['Authorization' => "Bearer $token"])
        ->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('meta.total', 3);
});

it('shows, updates (partial) and deletes own project', function () {
    [, $company, $token] = carbonDev();
    $h = ['Authorization' => "Bearer $token"];
    $p = CarbonProject::factory()->for($company)->create(['name' => 'Old']);

    $this->getJson("/api/v1/company/carbon-projects/{$p->id}", $h)->assertOk()->assertJsonPath('data.name', 'Old');
    $this->patchJson("/api/v1/company/carbon-projects/{$p->id}", ['name' => 'New', 'boundary' => json_encode(SQUARE)], $h)
        ->assertOk()->assertJsonPath('data.name', 'New')->assertJsonPath('data.boundary.type', 'Polygon');
    $this->patchJson("/api/v1/company/carbon-projects/{$p->id}", ['name' => ''], $h)->assertUnprocessable();
    $this->deleteJson("/api/v1/company/carbon-projects/{$p->id}", [], $h)->assertNoContent();
    expect(CarbonProject::count())->toBe(0);
});

/* ----------------------------------------------------------- submit */

it('submits draft and rejected projects', function () {
    [, $company, $token] = carbonDev();
    $h = ['Authorization' => "Bearer $token"];
    $draft = CarbonProject::factory()->for($company)->create();
    $rejected = CarbonProject::factory()->for($company)->create(['registry_status' => CarbonRegistryStatus::Rejected]);

    foreach ([$draft, $rejected] as $p) {
        $this->postJson("/api/v1/company/carbon-projects/{$p->id}/submit", [], $h)
            ->assertOk()->assertJsonPath('data.registry_status.value', 'submitted')->assertJsonPath('data.can_submit', false);
    }
});

it('rejects submit from every state that has no transition to submitted', function (CarbonRegistryStatus $from) {
    [, $company, $token] = carbonDev();
    $p = CarbonProject::factory()->for($company)->create(['registry_status' => $from]);

    $this->postJson("/api/v1/company/carbon-projects/{$p->id}/submit", [], ['Authorization' => "Bearer $token"])
        ->assertUnprocessable()->assertJsonPath('error.code', 'invalid_registry_transition');
    expect($p->fresh()->registry_status)->toBe($from);
})->with([
    CarbonRegistryStatus::Submitted, CarbonRegistryStatus::Registered, CarbonRegistryStatus::Active, CarbonRegistryStatus::Suspended,
]);

it('allows submit from under_review (resubmission) per the transition table', function () {
    [, $company, $token] = carbonDev();
    $p = CarbonProject::factory()->for($company)->create(['registry_status' => CarbonRegistryStatus::UnderReview]);

    $this->postJson("/api/v1/company/carbon-projects/{$p->id}/submit", [], ['Authorization' => "Bearer $token"])->assertOk();
});

it('keeps list query count bounded', function () {
    [, $company, $token] = carbonDev();
    CarbonProject::factory()->for($company)->count(12)->create();

    DB::enableQueryLog();
    $this->getJson('/api/v1/company/carbon-projects', ['Authorization' => "Bearer $token"])->assertOk();
    $small = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($small)->toBeLessThanOrEqual(14);
});

/* ----------------------------------------------------------- public */

it('lists only public projects, regardless of the flag', function () {
    config(['timber.signup.carbon_enabled' => false]);
    $vis = Company::factory()->publiclyVisible()->create(['type' => OrganisationType::CarbonDeveloper]);
    $hidden = Company::factory()->create(['type' => OrganisationType::CarbonDeveloper, 'status' => CompanyStatus::Pending]);
    $wrongType = Company::factory()->publiclyVisible()->create(['type' => OrganisationType::Supplier]);

    $ok = CarbonProject::factory()->active()->for($vis)->create(['project_type' => 'agroforestry']);
    CarbonProject::factory()->for($vis)->create(); // draft listing
    CarbonProject::factory()->active()->for($hidden)->create();
    CarbonProject::factory()->active()->for($wrongType)->create();
    CarbonProject::factory()->active()->for($vis)->create(['project_type' => 'reforestation']);

    $res = $this->getJson('/api/v1/carbon-projects')->assertOk()->assertJsonCount(2, 'data');
    $res->assertJsonMissingPath('data.0.id');
    $res->assertJsonMissingPath('data.0.verification_token');

    $this->getJson('/api/v1/carbon-projects?project_type[]=agroforestry')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.public_id', $ok->public_id);
});

it('shows public detail by public id only', function () {
    $company = Company::factory()->publiclyVisible()->create(['type' => OrganisationType::CarbonDeveloper]);
    $p = CarbonProject::factory()->active()->for($company)->create();
    $draft = CarbonProject::factory()->for($company)->create();

    $res = $this->getJson("/api/v1/carbon-projects/{$p->public_id}")->assertOk()
        ->assertJsonPath('data.public_id', $p->public_id)
        ->assertJsonPath('data.developer.slug', $company->slug);
    expect($res->json('data'))->not->toHaveKeys(['id', 'company_id', 'verification_token'])
        ->and(json_encode($res->json()))->not->toContain('@');

    $this->getJson("/api/v1/carbon-projects/{$p->id}")->assertNotFound();
    $this->getJson("/api/v1/carbon-projects/{$draft->public_id}")->assertNotFound();
});

it('verifies only registered and active projects', function () {
    $company = Company::factory()->publiclyVisible()->create(['type' => OrganisationType::CarbonDeveloper, 'status' => CompanyStatus::Verified]);
    $reg = CarbonProject::factory()->for($company)->create(['registry_status' => CarbonRegistryStatus::Registered]);

    $res = $this->getJson("/api/v1/carbon/verify/{$reg->public_id}")->assertOk()
        ->assertJsonPath('data.public_id', $reg->public_id)
        ->assertJsonPath('data.registry_status.value', 'registered')
        ->assertJsonPath('data.developer.verified', true)
        ->assertJsonPath('data.developer.slug', $company->slug);
    expect($res->json('data'))->not->toHaveKeys(['id', 'verification_token', 'company_id', 'estimated_credits_per_year']);

    foreach ([CarbonRegistryStatus::Draft, CarbonRegistryStatus::Submitted, CarbonRegistryStatus::Rejected, CarbonRegistryStatus::Suspended] as $s) {
        $p = CarbonProject::factory()->for($company)->create(['registry_status' => $s]);
        $this->getJson("/api/v1/carbon/verify/{$p->public_id}")->assertNotFound();
    }
    $this->getJson('/api/v1/carbon/verify/CTH-CARB-99999')->assertNotFound();
});

it('keeps public list query count bounded', function () {
    $company = Company::factory()->publiclyVisible()->create(['type' => OrganisationType::CarbonDeveloper]);
    CarbonProject::factory()->active()->for($company)->count(10)->create();

    DB::enableQueryLog();
    $this->getJson('/api/v1/carbon-projects')->assertOk();
    $n = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($n)->toBeLessThanOrEqual(8);
});
