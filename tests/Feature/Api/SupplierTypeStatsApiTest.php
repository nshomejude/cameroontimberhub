<?php

use App\Enums\OrganisationType;
use App\Models\Company;
use App\Models\User;

/**
 * GET /api/v1/dashboard — company-account `type_stats` v2 shape + `location`.
 */
function typeStatsDashboard(OrganisationType $type): array
{
    $user = User::factory()->create();
    $company = Company::factory()->create(['type' => $type, 'region' => 'Littoral', 'city' => 'Douala']);
    $company->users()->attach($user, ['role' => 'owner', 'is_primary' => true]);

    return test()->actingAs($user, 'sanctum')->getJson('/api/v1/dashboard')->assertOk()->json('data');
}

it('returns stable, unique, typed stats and a location object for each company type', function (OrganisationType $type, array $expectedKeys) {
    $data = typeStatsDashboard($type);
    $stats = collect($data['type_stats']);

    expect($data['type_stats_version'])->toBe(2)
        ->and($data['location'])->toBe(['region' => 'Littoral', 'city' => 'Douala'])
        ->and($stats->pluck('key')->all())->toBe($expectedKeys)
        ->and($stats->pluck('key')->unique()->count())->toBe($stats->count())
        ->and($stats->pluck('key')->intersect(['region', 'city']))->toBeEmpty();

    foreach ($stats as $stat) {
        expect($stat)->toHaveKeys(['key', 'value', 'kind', 'label'])
            ->and($stat['kind'])->toBeIn(['count', 'bool', 'text', 'money']);
    }
})->with([
    'processor' => [OrganisationType::Processor, ['capacities', 'transformations', 'output_volume_m3']],
    'logistics' => [OrganisationType::Logistics, ['shipments_assigned']],
    'carbon_developer' => [OrganisationType::CarbonDeveloper, ['carbon_projects', 'area_hectares', 'estimated_credits_per_year']],
    'retailer' => [OrganisationType::Retailer, ['active_products', 'local_market_visible']],
    'artisan' => [OrganisationType::Artisan, ['active_products']],
    'supplier' => [OrganisationType::Supplier, []],
]);

it('reports the retailer local-market flag as a bool kind', function () {
    $flag = collect(typeStatsDashboard(OrganisationType::Retailer)['type_stats'])->firstWhere('key', 'local_market_visible');

    expect($flag['kind'])->toBe('bool')->and($flag['value'])->toBeBool();
});

it('uses no buyer-worded labels on the supplier dashboard', function () {
    $data = typeStatsDashboard(OrganisationType::Processor);
    $labels = collect($data['stats'])->pluck('label')->merge(collect($data['type_stats'])->pluck('label'))->implode('|');

    expect($labels)->not->toContain('you posted')->not->toContain('Active requests')->not->toContain('Quotes to review');
});
