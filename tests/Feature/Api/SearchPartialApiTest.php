<?php

use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Models\Product;
use App\Models\Species;
use Illuminate\Support\Facades\DB;

/**
 * GET /api/v1/search?type=products — partial-word (prefix) matching.
 */
function partialFixture(): array
{
    $company = Company::factory()->publiclyVisible()->create();
    $hidden = Company::factory()->create(['status' => CompanyStatus::Pending]);

    $sapele = Species::factory()->create(['common_name' => 'Sapele', 'trade_names' => ['Aboudikro', 'Sapelli']]);
    $ayous = Species::factory()->create(['common_name' => 'Ayous', 'trade_names' => ['Obeche']]);
    $ebene = Species::factory()->create(['common_name' => 'Ébène']);

    $board = Product::factory()->active()->for($company)->for($sapele)->create(['name' => 'Planks 25mm']);
    $named = Product::factory()->active()->for($company)->for($ayous)->create(['name' => 'Sapele look-alike board']);
    $ayousBoard = Product::factory()->active()->for($company)->for($ayous)->create(['name' => 'Ayous board']);
    $ebony = Product::factory()->active()->for($company)->for($ebene)->create(['name' => 'Billets']);
    Product::factory()->draft()->for($company)->for($sapele)->create(['name' => 'Draft Sapele']);
    Product::factory()->active()->for($hidden)->for($sapele)->create(['name' => 'Hidden Sapele']);

    return compact('company', 'ebene', 'board', 'named', 'ayousBoard', 'ebony');
}

function partialSlugs($test, string $q): array
{
    return collect($test->getJson('/api/v1/search?type=products&q='.urlencode($q))->assertOk()->json('data'))->pluck('slug')->all();
}

it('matches partial words by prefix on species name', function () {
    $f = partialFixture();

    foreach (['sa', 'sape', 'sapele'] as $q) {
        expect(partialSlugs($this, $q))->toContain($f['board']->slug, $f['named']->slug)
            ->not->toContain($f['ayousBoard']->slug)
            ->not->toContain($f['ebony']->slug);
    }
});

it('ranks name-prefix matches ahead of species-only matches', function () {
    $f = partialFixture();
    $first = Product::factory()->active()->for($f['company'])->for($f['ebene'])->create(['name' => 'Sapele veneer']);

    expect(partialSlugs($this, 'sap')[0])->toBe($first->slug);
});

it('matches species trade names by prefix', function () {
    $f = partialFixture();

    expect(partialSlugs($this, 'abou'))->toBe([$f['board']->slug])
        ->and(partialSlugs($this, 'obe'))->toContain($f['ayousBoard']->slug)->not->toContain($f['board']->slug);
});

it('is accent-insensitive', function () {
    $f = partialFixture();

    expect(partialSlugs($this, 'ebe'))->toBe([$f['ebony']->slug])
        ->and(partialSlugs($this, 'ÉBÈ'))->toBe([$f['ebony']->slug]);
})->skip(fn () => ! app(App\Services\SearchSuggestService::class)->hasUnaccent(), 'unaccent unavailable on this database');

it('returns an empty set for a single character', function () {
    partialFixture();

    expect(partialSlugs($this, 's'))->toBe([]);
});

it('never exposes drafts or non-public companies', function () {
    partialFixture();
    $body = json_encode($this->getJson('/api/v1/search?type=products&q=sa')->json());

    expect($body)->not->toContain('Draft Sapele')->not->toContain('Hidden Sapele');
});

it('keeps the query count bounded', function () {
    partialFixture();
    DB::enableQueryLog();
    $this->getJson('/api/v1/search?type=products&q=sape')->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThan(25);
});
