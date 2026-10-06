<?php

use App\Models\Page;

it('does not represent the Cameroon-EU VPA as a currently active licensing framework on the homepage', function () {
    $response = $this->get(route('home'));

    $response->assertOk();
    $response->assertDontSee('Cameroon has signed a Voluntary Partnership Agreement with the EU, and legality', false);
    $response->assertDontSee('export with full FLEGT and SIGIF II documentation', false);
});

// The homepage FAQ was reduced to statements sourced from the repo (see
// lang/en/faq.php); the unsourced FLEGT/VPA explainer was removed with it, so
// the homepage must simply not present FLEGT as a current licensing framework.
it('does not present FLEGT licensing as a current framework on the homepage', function () {
    $response = $this->get(route('home'));

    $response->assertOk();
    $response->assertDontSee('FLEGT licence', false);
    $response->assertDontSee('FLEGT-licensed', false);
});

it('shows a real last-updated date on legal pages', function () {
    $page = Page::where('slug', 'terms')->first();

    if (! $page) {
        $termsData = collect(\Database\Seeders\PageSeeder::PAGES)->firstWhere('slug', 'terms');
        $page = Page::create($termsData);
    }

    $response = $this->get(route('terms'));

    $response->assertOk();
    $response->assertSee('Last updated '.$page->updated_at->format('j F Y'));
});
