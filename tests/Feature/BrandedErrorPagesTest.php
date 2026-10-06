<?php

it('renders the branded 404 page with noindex', function () {
    $this->get('/definitely-not-a-real-page-xyz')
        ->assertNotFound()
        ->assertSee('Page not found')
        ->assertSee('noindex', false)
        ->assertSee('Back to the home page');
});
