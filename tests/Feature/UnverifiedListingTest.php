<?php

use App\Enums\CompanyStatus;
use App\Models\Company;

function unverifiedListing(array $attrs = []): Company
{
    return Company::factory()->create($attrs + [
        'status' => CompanyStatus::Draft,
        'source' => Company::UNVERIFIED_LISTING_SOURCE,
        'external_id' => 'research-test-'.uniqid(),
        'needs_review' => false,
        'description' => 'Researched timber exporter.',
        'email' => 'info@example-listing.cm',
        'phone' => '+237 600 000 000',
    ]);
}

it('lists unverified listings publicly with an unverified label and no verified claim', function () {
    $company = unverifiedListing();

    expect(Company::listedPublicly()->whereKey($company->id)->exists())->toBeTrue()
        ->and(Company::publiclyVisible()->whereKey($company->id)->exists())->toBeFalse();

    $this->get(route('companies.show', $company->slug))
        ->assertOk()
        ->assertSee('Unverified listing')
        ->assertSee('info@example-listing.cm')
        ->assertDontSee('Verified profile')
        ->assertDontSee('CTH Verified Supplier')
        ->assertDontSee('Request Quote');
});

it('keeps review-flagged listings and other draft companies hidden', function () {
    $flagged = unverifiedListing(['needs_review' => true]);
    $draft = Company::factory()->create(['status' => CompanyStatus::Draft]);

    $this->get(route('companies.show', $flagged->slug))->assertNotFound();
    $this->get(route('companies.show', $draft->slug))->assertNotFound();
});

it('shows a listing company\'s products in the marketplace, labelled unverified', function () {
    $company = unverifiedListing();
    $product = \App\Models\Product::factory()->create([
        'company_id' => $company->id,
        'status' => \App\Enums\ProductStatus::Active,
        'product_type' => \App\Enums\ProductType::Other,
        'name' => 'Hardwood pallets',
    ]);

    expect(app(\App\Services\ProductCatalogueService::class)->base()->whereKey($product->id)->exists())->toBeTrue();

    $this->get(route('products.show', $product->slug))
        ->assertOk()
        ->assertSee('Unverified listing')
        ->assertDontSee('Verified Supplier');
});

it('refuses messages and inquiries to unverified listings', function () {
    $company = unverifiedListing();

    expect($company->canReceiveMessages())->toBeFalse();

    $this->post(route('inquiry.store', $company->slug), [])->assertNotFound();
});
