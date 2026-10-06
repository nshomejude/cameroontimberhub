<?php

use App\Enums\OrganisationType;
use App\Enums\ProductStatus;
use App\Models\CarbonProject;
use App\Models\Company;

function carbonProjectShowCompany(array $attributes = []): Company
{
    return Company::factory()->publiclyVisible()->create(array_merge([
        'type' => OrganisationType::CarbonDeveloper,
    ], $attributes));
}

it('shows an active project from a publicly visible carbon-developer company', function () {
    $company = carbonProjectShowCompany(['legal_name' => 'Bamenda Forest Restorers SARL']);
    $project = CarbonProject::factory()->active()->for($company)->create([
        'name' => 'Bamenda Highlands Restoration',
        'region' => 'North West',
        'area_hectares' => 1250,
        'estimated_credits_per_year' => 4200,
        'description' => 'Restoring degraded highland forest cover.',
    ]);

    $response = $this->get(route('carbon-projects.show', $project));

    $response->assertOk();
    $response->assertSee($project->name);
    $response->assertSee('North West');
    $response->assertSee($company->name);
});

it('404s for a draft/inactive project', function () {
    $company = carbonProjectShowCompany();
    $draft = CarbonProject::factory()->for($company)->create([
        'name' => 'Draft Project',
        'status' => ProductStatus::Draft,
    ]);

    $response = $this->get(route('carbon-projects.show', $draft));

    $response->assertNotFound();
});

it('404s for a project belonging to a non-publicly-visible company', function () {
    $company = Company::factory()->create([
        'type' => OrganisationType::CarbonDeveloper,
    ]); // not publiclyVisible: missing logo/species/contacts/badge
    $project = CarbonProject::factory()->active()->for($company)->create(['name' => 'Hidden Company Project']);

    $response = $this->get(route('carbon-projects.show', $project));

    $response->assertNotFound();
});

it('links the directory cards to the correct detail URL', function () {
    $company = carbonProjectShowCompany(['legal_name' => 'Douala Mangrove Carbon SARL']);
    $project = CarbonProject::factory()->active()->for($company)->create(['name' => 'Douala Mangrove Restoration']);

    $response = $this->get('/carbon-projects');

    $response->assertOk();
    $response->assertSee(route('carbon-projects.show', $project), false);
});

it('resolves a project by its public_id', function () {
    $company = carbonProjectShowCompany();
    $project = CarbonProject::factory()->active()->for($company)->create(['name' => 'Public Id Project']);

    expect($project->fresh()->public_id)->not->toBeEmpty();

    $this->get('/carbon-projects/'.$project->fresh()->public_id)->assertOk()->assertSee('Public Id Project');
    $this->get('/carbon-projects/'.$project->getKey())->assertOk()->assertSee('Public Id Project');
});

it('404s, not 500, for an unknown or malformed public_id', function () {
    $this->get('/carbon-projects/CTH-CARB-99999')->assertNotFound();
    $this->get('/carbon-projects/not-a-real-id')->assertNotFound();
    $this->get('/carbon-projects/99999999999999999999999')->assertNotFound();
});