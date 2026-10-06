<?php

use App\Models\Company;
use App\Models\Species;

/**
 * Home FAQ is sourced only from facts in the repo, translated, and the
 * FAQPage JSON-LD must equal the visible text. Also covers the public
 * templates that used to be English-only.
 */
beforeEach(function () {
    $this->seed(\Database\Seeders\PageSeeder::class);
    Company::factory()->count(2)->create(['status' => \App\Enums\CompanyStatus::Verified]);
    Species::factory()->count(3)->create(['is_published' => true]);
    config(['mobile.apk_url' => 'https://example.test/app.apk']);
});

function faqJsonLd(string $html): array
{
    preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $m);
    foreach ($m[1] as $json) {
        $data = json_decode($json, true);
        foreach ($data['@graph'] ?? [$data] as $node) {
            if (($node['@type'] ?? null) === 'FAQPage') {
                return $node['mainEntity'];
            }
        }
    }

    return [];
}

function faqSection(string $html): string
{
    preg_match('#<section[^>]*aria-labelledby="faq-heading".*?</section>#s', $html, $m);

    return $m[0] ?? '';
}

it('renders eight FAQ items in each locale and the JSON-LD equals the visible text', function (string $locale) {
    $html = $this->withSession(['locale' => $locale])->get('/')->assertOk()->getContent();

    $section = faqSection($html);
    preg_match_all('#<h3[^>]*>(.*?)</h3>#s', $section, $q);
    preg_match_all('#<p class="mt-3[^>]*>(.*?)</p>#s', $section, $a);

    expect($q[1])->toHaveCount(8)->and($a[1])->toHaveCount(8);

    $ld = faqJsonLd($html);
    expect($ld)->toHaveCount(8);

    foreach ($ld as $i => $item) {
        expect($item['name'])->toBe(html_entity_decode(trim($q[1][$i]), ENT_QUOTES))
            ->and($item['acceptedAnswer']['text'])->toBe(html_entity_decode(trim($a[1][$i]), ENT_QUOTES));
    }
})->with(['en', 'fr']);

it('shows the live species count, not a hardcoded number', function () {
    $html = $this->get('/')->getContent();
    $count = Species::published()->count();

    expect(faqSection($html))->toContain("currently lists {$count} timber species");

    Species::factory()->create(['is_published' => true]);
    $next = $this->get('/')->getContent();
    expect(faqSection($next))->toContain('currently lists '.($count + 1).' timber species');
});

it('speaks French in the FAQ when the locale is fr', function () {
    $section = faqSection($this->withSession(['locale' => 'fr'])->get('/')->getContent());

    expect($section)->toContain('Comment acheter du bois')
        ->and($section)->not->toContain('How do I buy timber');
});

it('drops the mobile app answer when no APK is published', function () {
    config(['mobile.apk_url' => null]);

    expect(faqJsonLd($this->get('/')->getContent()))->toHaveCount(7);
});

it('carries no unsourced specifics in the FAQ strings', function () {
    foreach (['en', 'fr'] as $locale) {
        $strings = collect(trans('faq', [], $locale))->flatMap(fn ($row) => [$row['q'], $row['a'] ?? ''])->implode(' ');

        expect($strings)->not->toMatch('/business days|MOQ|SIGIF|minimum order|jours ouvrables/i')
            ->and(str_replace('B2B', '', $strings))->not->toMatch('/\d/');
    }
});

it('renders the species directory in French', function () {
    $this->withSession(['locale' => 'fr'])->get('/species')->assertOk()
        ->assertSee('Fil d’Ariane', false)
        ->assertSee('Fermer les filtres', false)
        ->assertDontSee('aria-label="Species filters"', false);
});

it('shows French segment labels and intros on pricing', function () {
    $this->withSession(['locale' => 'fr'])->get('/pricing')->assertOk()
        ->assertSee('Vendre du bois localement')
        ->assertDontSee('Sell timber locally');

    $this->withSession(['locale' => 'en'])->get('/pricing')->assertOk()
        ->assertSee('Sell timber locally');
});

it('renders the domestic marketplace in French', function () {
    $this->withSession(['locale' => 'fr'])->get(route('domestic.marketplace'))->assertOk()
        ->assertSee('Appliquer les filtres')
        ->assertDontSee('Apply filters');
});
