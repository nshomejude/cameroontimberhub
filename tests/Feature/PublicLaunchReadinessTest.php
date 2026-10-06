<?php

use App\Models\Company;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Species;

/**
 * Launch-readiness audit of the public site: no dead links, honest numbers,
 * claims that match what the platform implements, FR/EN switching, WhatsApp
 * only when configured, and the SME programme page.
 */
beforeEach(function () {
    $this->seed(\Database\Seeders\PageSeeder::class);
});

it('renders no href="#" placeholder links on the home page', function () {
    $html = $this->get(route('home'))->assertOk()->getContent();

    expect($html)->not->toContain('href="#"');
});

it('renders a footer social icon only when its URL is configured', function () {
    config(['contact.social' => []]);
    $this->get(route('home'))->assertOk()
        ->assertDontSee('aria-label="LinkedIn"', false)
        ->assertDontSee('aria-label="YouTube"', false);

    config(['contact.social' => ['linkedin' => 'https://www.linkedin.com/company/example']]);
    $this->get(route('home'))->assertOk()
        ->assertSee('href="https://www.linkedin.com/company/example"', false)
        ->assertSee('aria-label="LinkedIn"', false)
        ->assertDontSee('aria-label="Facebook"', false);
});

it('shows WhatsApp links (header + floating button) only when a number is configured', function () {
    config(['contact.whatsapp' => '+237 6 70 41 62 38']);
    $with = $this->get(route('home'))->assertOk();
    $with->assertSee('https://wa.me/237670416238', false)
        ->assertSee('aria-label="Chat with us on WhatsApp"', false);
    expect(substr_count($with->getContent(), 'https://wa.me/237670416238'))->toBe(2);

    config(['contact.whatsapp' => '']);
    $this->get(route('home'))->assertOk()
        ->assertDontSee('wa.me/', false)
        ->assertDontSee('aria-label="Chat with us on WhatsApp"', false);
});

it('renders a visible FR | EN toggle with aria-pressed and posts to the locale route', function () {
    $html = $this->get(route('home'))->assertOk()->getContent();

    expect($html)
        ->toContain('action="'.route('locale.set', 'fr').'"')
        ->toContain('action="'.route('locale.set', 'en').'"')
        ->toMatch('/<button type="submit" lang="en" aria-pressed="true"/')
        ->toMatch('/<button type="submit" lang="fr" aria-pressed="false"/');

    $fr = $this->withSession(['locale' => 'fr'])->get(route('home'))->getContent();
    expect($fr)->toMatch('/<button type="submit" lang="fr" aria-pressed="true"/');
});

it('keeps the full language list under More', function () {
    $this->get(route('home'))->assertOk()
        ->assertSee('Deutsch')
        ->assertSee('Español')
        ->assertSee('中文');
});

it('uses claims that match the platform in the utility bar and home copy', function () {
    $this->get(route('home'))->assertOk()
        ->assertDontSee('Quality Assurance')
        ->assertDontSee('Secure B2B Transactions')
        ->assertDontSee('Secure Transactions')
        ->assertDontSee('Global Buyer Network')
        ->assertSee('Document-reviewed suppliers')
        ->assertSee('Export documentation support')
        ->assertSee('Request quotes directly from suppliers');
});

it('does not fabricate a "5+" markets floor or padded stats on an empty database', function () {
    $html = $this->get(route('home'))->assertOk()->getContent();

    expect($html)
        ->not->toContain('Countries Served')
        ->not->toContain('RFQs Completed')
        ->not->toContain('>5+<')
        ->not->toContain('>10+<')
        ->not->toContain('>15+<')
        ->not->toContain('>0+<');
});

it('shows only computed stats and hides those below the display threshold', function () {
    Species::factory()->count(5)->create(['is_published' => true]);

    $html = $this->get(route('home'))->assertOk()->getContent();

    expect($html)->toContain('Timber species catalogued')
        ->not->toContain('Products publicly listed')
        ->not->toContain('Suppliers with a verification badge');
});

it('renders the hero headline exactly once', function () {
    $html = $this->get(route('home'))->assertOk()->getContent();

    expect(substr_count($html, '<h1'))->toBe(1)
        ->and(substr_count($html, 'Connect. Source.'))->toBe(1);
});

it('has a How we verify block with the four steps, disclaimer and link to About', function () {
    $this->get(route('home'))->assertOk()
        ->assertSee('How we verify suppliers')
        ->assertSee('Business registration documents reviewed by our compliance team')
        ->assertSee('Expired or withdrawn evidence results in badge revocation')
        ->assertSee('Buyers should conduct final due diligence before any transaction.')
        ->assertSee(route('about').'#how-we-verify', false);

    $this->get(route('about'))->assertOk()->assertSee('id="how-we-verify"', false);
});

it('serves the home page in French when the locale is fr', function () {
    $this->withSession(['locale' => 'fr'])->get(route('home'))->assertOk()
        ->assertSee('Comment nous vérifions les fournisseurs')
        ->assertSee('Fournisseurs dont les documents sont examinés')
        ->assertDontSee('How we verify suppliers');
});

it('keeps the About page free of unsourced claims after the data migration', function () {
    $page = \App\Models\Page::where('slug', 'about')->first();
    $page->update(['data' => array_merge($page->data, ['why_points' => [
        'Over 22 million hectares of forest cover',
        'Diverse hardwood species of global commercial value',
    ]])]);

    $migration = require base_path('database/migrations/2026_10_06_130000_remove_unsourced_claims_from_about_page.php');
    $migration->up();

    $this->get(route('about'))->assertOk()
        ->assertDontSee('22 million')
        ->assertDontSee('Favourable trade agreements')
        ->assertSee('Diverse hardwood species');
});

it('does not show export-market or completed-RFQ stats on the About page', function () {
    $this->get(route('about'))->assertOk()
        ->assertDontSee('Export markets reached')
        ->assertDontSee('RFQs Completed');
});

it('serves /sme-programme in English and French with registration and contact CTAs', function () {
    $this->get(route('sme.programme'))->assertOk()
        ->assertSee('Sell your timber to more buyers')
        ->assertSee(route('register'), false)
        ->assertSee(route('contact'), false)
        ->assertDontSee('noindex', false);

    $this->withSession(['locale' => 'fr'])->get('/sme-programme')->assertOk()
        ->assertSeeText("Vendez votre bois à plus d'acheteurs")
        ->assertSee('Créer un compte fournisseur')
        ->assertSee(route('register'), false)
        ->assertSee(route('contact'), false);
});

it('makes no endorsement claim on the SME programme page', function () {
    $html = strtolower($this->get(route('sme.programme'))->assertOk()->getContent());

    expect($html)->not->toContain('ministry')->not->toContain('ministère')->not->toContain('endorsed by');
});

it('only claims a free plan on the SME page when a free supplier plan exists', function () {
    $this->get(route('sme.programme'))->assertOk()->assertDontSee('free plan with a basic listing');

    Plan::factory()->create(['segment' => 'sell', 'price_amount' => 0, 'is_active' => true, 'slug' => 'free-sme']);

    $this->get(route('sme.programme'))->assertOk()->assertSee('free plan with a basic listing');
});

it('links the SME programme and How we verify from the footer', function () {
    $this->get(route('home'))->assertOk()
        ->assertSee(route('sme.programme'), false)
        ->assertSee('How we verify');
});

it('lists the SME programme in the sitemap', function () {
    $this->get('/sitemap.xml')->assertOk()->assertSee(route('sme.programme'), false);
});

it('translates the formerly English-only public views when the locale is fr', function () {
    $this->withSession(['locale' => 'fr'])->get(route('mobile.app'))->assertOk()
        ->assertSeeText("L'application acheteur est en développement");

    $this->withSession(['locale' => 'fr'])->get(route('species.index'))->assertOk()
        ->assertSee('Annuaire des essences de bois');

    $this->withSession(['locale' => 'en'])->get(route('mobile.app'))->assertOk()->assertSee('The buyer app is in development');
});

it('fixes the headquarters typo on the contact page', function () {
    $this->get(route('contact'))->assertOk()->assertDontSee('head quarters')->assertDontSee('Head Quarters');
});

it('has no white text on timber-400 backgrounds and a readable newsletter placeholder', function () {
    $offenders = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));
    foreach ($iterator as $file) {
        if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }
        foreach (preg_split('/\R/', file_get_contents($file->getPathname())) as $n => $line) {
            if (preg_match('/bg-timber-[34]00\b/', $line) && preg_match('/\btext-white\b/', $line)) {
                $offenders[] = $file->getFilename().':'.($n + 1);
            }
        }
    }
    expect($offenders)->toBe([]);

    $layout = file_get_contents(resource_path('views/components/layouts/app.blade.php'));
    expect($layout)->not->toContain('placeholder:text-ink-soft/60');
});

it('keeps the pricing page honest: three primary tabs, no gallery bullet for buyers, no proposed-prices wording', function () {
    $this->seed(\Database\Seeders\PlanSeeder::class);

    $response = $this->get(route('pricing'))->assertOk();
    $html = $response->getContent();

    $response->assertSee('Buyer')->assertSee('Supplier')->assertSee('Exporter')->assertSee('More')
        ->assertDontSee('proposed Cameroon Timber Hub launch list prices')
        ->assertSee('confirmed at checkout');

    // Gallery bullets exist only inside the "sell" section.
    $buySection = substr($html, strpos($html, 'id="buy"'), strpos($html, 'id="sell"') - strpos($html, 'id="buy"'));
    expect($buySection)->not->toContain('gallery images');
});

it('lists only payment gateways that are actually configured on the pricing page', function () {
    $this->get(route('pricing'))->assertOk()->assertDontSee('Payment methods available');
});

it('redirects /help to the live contact page', function () {
    $this->get('/help')->assertRedirect('/contact');
    $this->get('/contact')->assertOk();
});
