<?php

use App\Models\Company;
use App\Models\Product;
use App\Models\Species;

it('emits no fr hreflang alternate', function () {
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->not->toContain('hreflang="fr"')
        ->toContain('hreflang="en"')
        ->toContain('hreflang="x-default"');
});

it('does not repeat the brand in the home title and uses the Page | Brand pattern', function () {
    $html = $this->get('/')->assertOk()->getContent();

    preg_match('#<title>(.*?)</title>#s', $html, $m);
    expect(html_entity_decode($m[1]))->toBe('Cameroon Timber Hub | Verified Cameroon Timber Suppliers');
    expect(substr_count($m[1], 'Cameroon Timber Hub'))->toBe(1);

    $this->get(route('species.index'))->assertOk()
        ->assertSee('<title>Cameroon Timber Species Directory | Cameroon Timber Hub</title>', false);
    $this->get(route('directory'))->assertOk()
        ->assertSee('<title>Verified Cameroon Timber Suppliers Directory | Cameroon Timber Hub</title>', false);
    $this->get(route('marketplace'))->assertOk()
        ->assertSee('<title>Cameroon Timber Marketplace: Sawn Timber, Logs, Veneer | Cameroon Timber Hub</title>', false);
});

it('titles species and company detail pages per the pattern', function () {
    $species = Species::factory()->create(['common_name' => 'Iroko']);
    $this->get(route('species.show', $species->slug))->assertOk()
        ->assertSee('<title>Iroko Timber from Cameroon: Properties and Uses | Cameroon Timber Hub</title>', false);

    $company = Company::factory()->publiclyVisible()->create(['trade_name' => 'Acme Sawmill', 'meta_title' => null]);
    $this->get(route('companies.show', $company->slug))->assertOk()
        ->assertSee('Acme Sawmill | Verified Cameroon Timber Supplier | Cameroon Timber Hub', false);
});

it('ends species meta descriptions without a literal ellipsis', function () {
    $species = Species::factory()->create([
        'description' => 'Iroko is a durable hardwood. It is used for joinery and furniture across many markets worldwide because of its stability, colour and resistance to decay in outdoor use.',
        'meta_description' => 'Iroko is a durable hardwood used for joinery and furniture across many markets worldwide because of its stability, colour and resistance to...',
    ]);

    $html = $this->get(route('species.show', $species->slug))->assertOk()->getContent();
    preg_match('/<meta name="description" content="([^"]*)">/', $html, $m);

    expect(html_entity_decode($m[1]))->not->toEndWith('...')->not->toEndWith('…');
});

it('uses the 1200x630 default og:image with dimensions and alt, but keeps page-specific images', function () {
    $html = $this->get(route('species.index'))->assertOk()->getContent();

    expect($html)->toContain('<meta property="og:image" content="'.url('/brand/og-default-1200x630.png').'">')
        ->toContain('<meta property="og:image:width" content="1200">')
        ->toContain('<meta property="og:image:height" content="630">')
        ->toContain('og:image:alt')
        ->toContain('twitter:image:alt');

    $size = getimagesize(public_path('brand/og-default-1200x630.png'));
    expect([$size[0], $size[1]])->toBe([1200, 630]);

    $home = $this->get('/')->assertOk()->getContent();
    expect($home)->toContain('timber-logs-forest.jpg')
        ->not->toContain('<meta property="og:image:width"');
});

it('includes lastmod on every sitemap entry and lists product detail URLs', function () {
    $product = Product::factory()->active()->for(Company::factory()->publiclyVisible())->create();
    $hidden = Product::factory()->active()->for(Company::factory()->create(['status' => 'pending']))->create();

    $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

    $entries = preg_match_all('#<url>(.*?)</url>#s', $xml, $m);
    expect($entries)->toBeGreaterThan(5);
    foreach ($m[1] as $entry) {
        expect($entry)->toContain('<lastmod>');
    }

    expect($xml)->toContain(route('products.show', $product->slug))
        ->not->toContain(route('products.show', $hidden->slug));
    expect(simplexml_load_string($xml))->not->toBeFalse();
});

it('serves llms.txt with a key facts section and llms-full.txt with species and glossary', function () {
    Species::factory()->create(['common_name' => 'Ayous', 'description' => 'Ayous is a light hardwood.']);

    $llms = $this->get('/llms.txt')->assertOk()->getContent();
    expect($llms)->toContain('## Key facts')
        ->toContain('info@cameroontimberhub.com')
        ->toContain(route('pricing'))
        ->toContain(route('mobile.app'))
        ->toContain('Compliance review')
        ->toContain('1 published timber species');

    $full = $this->get('/llms-full.txt')->assertOk()->getContent();
    expect($full)->toContain('## Key facts')->toContain('### Ayous')->toContain('Ayous is a light hardwood.');
});

it('marks private and transactional routes noindex', function () {
    foreach (['/login', '/register', '/forgot-password', '/search?q=iroko', '/request-quote/thanks'] as $path) {
        $response = $this->get($path);
        $html = $response->getContent();
        $hasMeta = str_contains($html, 'content="noindex');
        $hasHeader = str_contains((string) $response->headers->get('X-Robots-Tag'), 'noindex');
        expect($hasMeta || $hasHeader)->toBeTrue("{$path} must be noindex (status {$response->getStatusCode()})");
    }

    foreach (['/account', '/account/orders', '/messages', '/dashboard', '/email/verify', '/reset-password/sometoken', '/track/abc'] as $path) {
        $response = $this->get($path);
        // A guest bounced to /login has no indexable body at all.
        $ok = $response->isRedirect() || str_contains((string) $response->headers->get('X-Robots-Tag'), 'noindex');
        expect($ok)
            ->toBeTrue("{$path} header (status {$response->getStatusCode()})");
    }

    // The RFQ wizard view is itself noindex (pre-existing), so it is excluded from the sitemap.
    expect($this->get('/sitemap.xml')->getContent())->not->toContain(route('rfq.create'));
});

it('omits AggregateRating on company pages without reviews and keeps it with real ones', function () {
    $company = Company::factory()->publiclyVisible()->create(['rating_avg' => null, 'rating_count' => 0]);
    $this->get(route('companies.show', $company->slug))->assertOk()->assertDontSee('AggregateRating', false);

    $rated = Company::factory()->publiclyVisible()->create(['rating_avg' => 4.5, 'rating_count' => 3]);
    $this->get(route('companies.show', $rated->slug))->assertOk()->assertSee('AggregateRating', false);
});

it('omits the Product Offer block when there is no real price', function () {
    $product = Product::factory()->active()->for(Company::factory()->publiclyVisible())
        ->create(['price_amount' => null, 'price_currency' => null]);

    $this->get(route('products.show', $product->slug))->assertOk()->assertDontSee('"offers"', false);
});

it('emits no Organization telephone when the configured phone is empty', function () {
    config(['contact.phones' => []]);

    $html = $this->get('/')->assertOk()->getContent();
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
    $org = json_decode($m[1], true)['@graph'][0];

    expect($org)->not->toHaveKey('telephone');
});

it('flags every private path pattern as noindex and leaves public pages indexable', function () {
    foreach (['/login', '/register', '/password/reset', '/reset-password/tok', '/email/verify', '/email/verify/1/abc', '/search', '/request-quote/thanks',
        '/account', '/account/orders', '/dashboard', '/dashboard/x', '/messages', '/messages/5', '/track/abc', '/verify/abc', '/inquiry/1/verify'] as $path) {
        expect(\App\Http\Middleware\NoindexPrivatePages::matches(\Illuminate\Http\Request::create($path)))->toBeTrue($path);
    }

    foreach (['/', '/species', '/companies', '/marketplace', '/request-quote', '/pricing', '/cameroon-timber-suppliers'] as $path) {
        expect(\App\Http\Middleware\NoindexPrivatePages::matches(\Illuminate\Http\Request::create($path)))->toBeFalse($path);
    }
});
