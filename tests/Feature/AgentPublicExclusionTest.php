<?php

/*
 * Agent Ingestion Gateway: agent-created companies/products are moderation
 * pending and must never appear on any public surface (search, directory,
 * marketplace, product/company pages, public API, sitemap).
 */

use App\Actions\ApiKeys\IssueAgentApiKey;
use App\Enums\CompanyStatus;
use App\Enums\ProductStatus;
use App\Models\Company;
use App\Models\Product;
use App\Models\Species;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/** @return array{company: Company, product: Product} */
function pendingAgentSubmission($test): array
{
    $r = app(IssueAgentApiKey::class)->execute('Hermes', ['agent:ingest', 'agent:read'], 30);
    app('auth')->forgetGuards();
    $h = ['Authorization' => 'Bearer '.$r['plain_text_token'], 'Accept' => 'application/json'];

    $id = $test->postJson('/api/v1/agent/suppliers', [
        'external_id' => 'zz-1',
        'legal_name' => 'Zzqxpending Timber SARL',
        'description' => 'Sawmill and exporter of zzqxpending hardwoods.',
        'supplier_type' => 'exporter',
        'email' => 'sales@zzqx.cm',
        'city' => 'Douala',
        'region' => 'Littoral',
        'contacts' => [['name' => 'Jean', 'role' => 'Sales', 'email' => 'jean@zzqx.cm']],
    ], $h)->assertCreated()->json('data.id');

    $test->postJson("/api/v1/agent/suppliers/{$id}/products", [
        'external_id' => 'zz-p-1',
        'name' => 'Zzqxpending Iroko Boards',
        'product_type' => 'sawn_timber',
        'species_id' => Species::factory()->create()->id,
        'price_amount' => 650000,
        'price_currency' => 'XAF',
        'price_unit' => 'm3',
    ], $h)->assertCreated();

    app('auth')->forgetGuards();

    return ['company' => Company::findOrFail($id), 'product' => Product::where('company_id', $id)->firstOrFail()];
}

function expectAgentSubmissionHidden($test, array $s): void
{
    $listing = [
        '/companies?search=zzqxpending',
        '/companies',
        '/marketplace',
        '/marketplace?q=zzqxpending',
        '/search?q=zzqxpending',
        '/buy-cameroon-wood?q=zzqxpending',
        '/sitemap.xml',
        '/api/v1/products?q=zzqxpending',
        '/api/v1/products',
        '/api/v1/suppliers?q=zzqxpending',
        '/api/v1/suppliers',
        '/api/v1/search?q=zzqxpending',
    ];

    foreach ($listing as $url) {
        $body = $test->get($url, ['Accept' => 'application/json'])->getContent();
        expect(stripos($body, 'Zzqxpending Timber'))->toBeFalse("company name leaked on {$url}")
            ->and(stripos($body, 'Zzqxpending Iroko'))->toBeFalse("product name leaked on {$url}")
            ->and(stripos($body, (string) $s['company']->slug))->toBeFalse("company slug leaked on {$url}")
            ->and(stripos($body, (string) $s['product']->slug))->toBeFalse("product slug leaked on {$url}");
    }

    foreach ([
        "/companies/{$s['company']->slug}",
        "/marketplace/{$s['product']->slug}",
        "/api/v1/products/{$s['product']->slug}",
        "/api/v1/suppliers/{$s['company']->slug}",
    ] as $url) {
        expect($test->get($url, ['Accept' => 'application/json'])->getStatusCode())->toBeIn([403, 404], "page open: {$url}");
    }
}

it('hides a pending agent company and draft product from every public surface', function () {
    expectAgentSubmissionHidden($this, pendingAgentSubmission($this));
});

it('hides an active product that belongs to an unverified agent company', function () {
    $s = pendingAgentSubmission($this);
    $s['product']->forceFill(['status' => ProductStatus::Active, 'needs_review' => false])->save();
    $s['company']->forceFill(['status' => CompanyStatus::Pending])->save();

    expectAgentSubmissionHidden($this, $s);
});

it('hides a still-unreviewed product of a verified company', function () {
    $s = pendingAgentSubmission($this);
    $s['company']->forceFill(['status' => CompanyStatus::Verified])->save();

    expectAgentSubmissionHidden($this, $s);
});

