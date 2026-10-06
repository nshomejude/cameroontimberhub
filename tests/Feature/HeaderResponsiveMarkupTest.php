<?php

// Server-side markup contract for the responsive header (tablet widths 768-1100px
// used to wrap/clip the utility bar and nav). Visual behaviour is checked by eye.

function headerMarkup(): string
{
    $html = test()->get('/')->assertOk()->getContent();
    preg_match('/<header\b.*?<\/header>/s', $html, $m);
    expect($m)->not->toBeEmpty();

    return $m[0];
}

function utilityBarMarkup(): string
{
    $html = test()->get('/')->assertOk()->getContent();
    preg_match('/<div[^>]*data-utility-bar.*?<\/header>/s', $html, $m);
    expect($m)->not->toBeEmpty();

    return explode('<header', $m[0])[0];
}

it('shows a Join as supplier link in the desktop header and the mobile drawer', function () {
    $header = headerMarkup();
    $sme = route('sme.programme');

    expect($header)->toContain('data-nav-sme')->toContain('data-drawer-sme');
    expect(substr_count($header, 'href="'.$sme.'"'))->toBeGreaterThanOrEqual(2);
});

it('keeps the Domestic Market dropdown entry', function () {
    expect(headerMarkup())->toContain(__('messages.nav.domestic_market'));
});

it('never lets header nav links wrap', function () {
    $header = headerMarkup();
    preg_match('/<nav class="ml-auto hidden[^"]*"/', $header, $nav);
    expect($nav[0] ?? '')->toContain('whitespace-nowrap');

    preg_match_all('/<a [^>]*class="([^"]*text-sm[^"]*)"/', $header, $links);
    expect($links[1])->not->toBeEmpty();
    foreach ($links[1] as $class) {
        // Dropdown rows and drawer items live in their own containers; header-bar links must not wrap.
        if (str_contains($class, 'block')) {
            continue;
        }
        expect($class)->toContain('whitespace-nowrap');
    }
});

it('renders the utility bar as a single non-wrapping overflow-hidden row', function () {
    $bar = utilityBarMarkup();

    expect($bar)->toContain('whitespace-nowrap')->toContain('overflow-hidden')->toContain('h-9');
});

it('switches to the drawer layout until the xl breakpoint', function () {
    $header = headerMarkup();

    expect($header)->toContain('xl:hidden')->toContain('xl:flex')->not->toContain('lg:flex')->not->toContain('lg:hidden');
});

it('uses no fixed pixel widths above 360px in the header or utility bar (page max-w container excluded)', function () {
    $markup = headerMarkup().utilityBarMarkup();

    preg_match_all('/(?<![-\w])(?:min-)?w-\[(\d+)px\]/', $markup, $m);
    foreach ($m[1] as $px) {
        expect((int) $px)->toBeLessThanOrEqual(360);
    }
});
