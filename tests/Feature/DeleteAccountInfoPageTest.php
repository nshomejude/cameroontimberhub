<?php

it('is accurate and complete in English', function () {
    $res = $this->get('/delete-account')->assertOk();

    $res->assertSee('Go to Settings, then Delete account.', false)
        ->assertSee('href="'.route('account.delete').'"', false)
        ->assertSee('info@cameroontimberhub.com', false)
        ->assertSee('as needed to meet legal, tax and accounting obligations', false)
        ->assertDontSee('noindex', false);

    expect(preg_match('/\d+\s*(days|years)/i', strip_tags($res->getContent())))->toBe(0);
});

it('is served in French from the session locale', function () {
    $res = $this->withSession(['locale' => 'fr'])->get('/delete-account')->assertOk();

    $res->assertSee('Allez dans Paramètres, puis Supprimer le compte.', false)
        ->assertSee('href="'.route('account.delete').'"', false)
        ->assertSee('info@cameroontimberhub.com', false)
        ->assertSee('obligations légales, fiscales et comptables', false)
        ->assertDontSee('noindex', false);

    expect(preg_match('/\d+\s*(jours|ans|days|years)/iu', strip_tags($res->getContent())))->toBe(0);
});

it('is listed in the sitemap and linked from the footer, and not noindex', function () {
    $this->get('/sitemap-1.xml')->assertOk()->assertSee(route('account.delete.info'), false);

    $html = $this->get('/')->assertOk()->getContent();
    expect($html)->toContain('href="'.route('account.delete.info').'"');

    $this->get('/delete-account')->assertHeaderMissing('X-Robots-Tag');
});
