<?php

use Illuminate\Support\Facades\File;

it('uses one brand green for manifest and layout theme colour', function () {
    $manifest = json_decode(File::get(public_path('manifest.webmanifest')), true, 512, JSON_THROW_ON_ERROR);
    $layout = File::get(resource_path('views/components/layouts/app.blade.php'));

    expect($manifest['theme_color'])->toBe('#21362b');
    expect($layout)->toContain('<meta name="theme-color" content="#21362b">');
    expect($manifest['background_color'])->toBe('#FCFCF9');
});

it('defines the forest and bark scales as the footer green ladder', function () {
    $css = File::get(resource_path('css/app.css'));

    expect($css)->toContain('--color-forest-700: #21362b')
        ->toContain('--color-bark-700: #21362b')
        ->toContain('--color-bark-800: #1a2c22')
        ->toContain('--color-bark-900: #12251b');
});

it('keeps retired green hexes out of views, css and js', function () {
    $retired = ['#0a5223', '#15703d', '#07533d', '#031c12', '#1f7d45', '#073e20', '#052d1a', '#1b3425', '#254f35', '#0f2e1f', '#173526'];
    $offenders = [];

    foreach (['views', 'css', 'js'] as $dir) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path($dir), FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $content = strtolower(File::get($file->getPathname()));
            foreach ($retired as $hex) {
                if (str_contains($content, $hex)) {
                    $offenders[] = $file->getPathname().' '.$hex;
                }
            }
        }
    }

    expect($offenders)->toBe([]);
});
