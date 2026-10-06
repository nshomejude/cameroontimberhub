<?php

use Illuminate\Support\Facades\File;

function pwaManifest(): array
{
    return json_decode(File::get(public_path('manifest.webmanifest')), true, 512, JSON_THROW_ON_ERROR);
}

it('serves a valid manifest with the required keys', function () {
    $m = pwaManifest();

    foreach (['id', 'name', 'short_name', 'start_url', 'scope', 'display', 'lang', 'dir', 'categories', 'icons', 'shortcuts', 'theme_color', 'background_color'] as $key) {
        expect($m)->toHaveKey($key);
    }
    expect($m['theme_color'])->toBe('#21362b')
        ->and($m['background_color'])->toBe('#FCFCF9')
        ->and($m['orientation'])->toBe('any');
});

it('references icons that exist with the declared dimensions', function () {
    $m = pwaManifest();
    $files = [];

    foreach ($m['icons'] as $icon) {
        $path = public_path(ltrim($icon['src'], '/'));
        expect(is_file($path))->toBeTrue("missing {$icon['src']}");
        [$w, $h] = getimagesize($path);
        expect("{$w}x{$h}")->toBe($icon['sizes']);
        $files[$icon['purpose']] = $icon['src'];
    }

    expect($files['maskable'])->not->toBe($files['any'])
        ->and($files['maskable'])->toBe('/icons/icon-maskable-512.png');
});

it('only declares shortcuts that resolve to real routes', function () {
    foreach (pwaManifest()['shortcuts'] as $shortcut) {
        $route = app('router')->getRoutes()->match(Illuminate\Http\Request::create($shortcut['url'], 'GET'));
        expect($route->getName())->not->toBe('page.show', "{$shortcut['url']} only matches the CMS catch-all");
    }
});

it('keeps the layout meta in sync with the manifest', function () {
    $layout = File::get(resource_path('views/components/layouts/app.blade.php'));

    expect($layout)->toContain('<meta name="theme-color" content="'.pwaManifest()['theme_color'].'">')
        ->toContain('<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">')
        ->toContain('apple-mobile-web-app-status-bar-style');

    $apple = public_path('icons/apple-touch-icon.png');
    expect(is_file($apple))->toBeTrue();
    expect(array_slice(getimagesize($apple), 0, 2))->toBe([180, 180]);
});

it('writes the brand green into the dynamic theme-color in app.js', function () {
    expect(File::get(resource_path('js/app.js')))->toContain("'#21362b'");
});

it('has a service worker that never caches authenticated areas or bad responses', function () {
    $sw = File::get(public_path('sw.js'));

    expect($sw)->toContain("'cth-shell-v3'")->not->toContain('cth-shell-v2');
    foreach (['/account', '/messages', '/rfq', '/orders', '/dashboard', '/admin', '/exporter', '/login', '/logout', '/register', '/password', '/email', '/security', '/settings', '/disputes', '/billing', '/payments', '/api'] as $prefix) {
        expect($sw)->toContain("'{$prefix}'");
    }
    expect($sw)->toContain('resp.ok')
        ->toContain("resp.type !== 'basic'")
        ->toContain('no-store')
        ->toContain('MAX_RUNTIME_ENTRIES')
        ->toContain("'logout'")
        ->toContain('cth-auth');
    expect(File::get(resource_path('js/app.js')))->toContain("postMessage('logout')");
});

it('evaluates the service worker cacheability helpers correctly (node)', function () {
    $node = trim((string) @shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where node 2>NUL' : 'command -v node'));
    if ($node === '') {
        $this->markTestSkipped('node not available');
    }
    $node = strtok($node, "\r\n");

    $script = <<<'JS'
const fs = require('fs');
const src = fs.readFileSync(process.argv[2], 'utf8');
const pick = (name) => { const m = src.match(new RegExp('(?:async )?function ' + name + '[\\s\\S]*?\\n}\\n')); return m[0]; };
const consts = src.match(/const DENY_PREFIXES[\s\S]*?\];\n/)[0] + src.match(/const PUBLIC_PREFIXES[\s\S]*?\];\n/)[0];
eval(consts + ['matchesPrefix', 'isDeniedPath', 'isPublicPath', 'isCacheableResponse'].map(pick).join('\n') +
 `globalThis.t = { isDeniedPath, isPublicPath, isCacheableResponse };`);
const r = (o) => ({ ok: true, status: 200, type: 'basic', headers: new Map(Object.entries(o.h || {})), ...o });
const out = {
  deny: ['/account', '/account/orders', '/messages/5', '/rfq/1/order', '/api/v1/x', '/billing'].every(globalThis.t.isDeniedPath),
  allow: ['/', '/marketplace', '/marketplace/some-slug', '/companies/x', '/species', '/pricing'].every(globalThis.t.isPublicPath),
  notPublic: !globalThis.t.isPublicPath('/account') && !globalThis.t.isPublicPath('/marketplacefoo'),
  ok: globalThis.t.isCacheableResponse(r({})),
  err: !globalThis.t.isCacheableResponse(r({ ok: false, status: 500 })),
  redirect: !globalThis.t.isCacheableResponse(r({ type: 'opaqueredirect' })),
  priv: !globalThis.t.isCacheableResponse(r({ h: { 'Cache-Control': 'private, max-age=0' } })),
  nostore: !globalThis.t.isCacheableResponse(r({ h: { 'Cache-Control': 'no-store' } })),
};
console.log(JSON.stringify(out));
JS;
    $file = tempnam(sys_get_temp_dir(), 'sw').'.js';
    file_put_contents($file, $script);
    // Headers are a Map in the stub; adapt .get/.has already provided by Map.
    $json = shell_exec('"'.$node.'" "'.$file.'" "'.public_path('sw.js').'" 2>&1');
    @unlink($file);

    $result = json_decode(trim((string) $json), true);
    expect($result)->toBeArray("node output: {$json}");
    foreach ($result as $name => $passed) {
        expect($passed)->toBeTrue("check {$name} failed");
    }
});
