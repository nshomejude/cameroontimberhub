<?php

/*
 * Reproducible PWA icon generation (PHP GD, runs on PHP 8.3+).
 *
 *   php ops/generate-pwa-icons.php
 *
 * Reads public/icons/icon-512.png and writes:
 *  - public/icons/icon-maskable-512.png  logo scaled into the central 80% safe
 *    zone on solid #07533D (the manifest theme colour).
 *  - public/icons/apple-touch-icon.png   180x180, only when missing/wrong size.
 */

$root = dirname(__DIR__).'/public/icons';
$src = imagecreatefrompng($root.'/icon-512.png');
if (! $src) {
    fwrite(STDERR, "Cannot read icon-512.png\n");
    exit(1);
}
[$sw, $sh] = [imagesx($src), imagesy($src)];

$bg = [0x07, 0x53, 0x3D];

function compose($src, int $sw, int $sh, int $size, float $scale, array $bg)
{
    $dst = imagecreatetruecolor($size, $size);
    imagealphablending($dst, true);
    imagefill($dst, 0, 0, imagecolorallocate($dst, ...$bg));
    $box = (int) round($size * $scale);
    $ratio = min($box / $sw, $box / $sh);
    $w = (int) round($sw * $ratio);
    $h = (int) round($sh * $ratio);
    imagecopyresampled($dst, $src, (int) (($size - $w) / 2), (int) (($size - $h) / 2), 0, 0, $w, $h, $sw, $sh);

    return $dst;
}

imagepng(compose($src, $sw, $sh, 512, 0.80, $bg), $root.'/icon-maskable-512.png', 9);

$apple = $root.'/apple-touch-icon.png';
$info = is_file($apple) ? getimagesize($apple) : false;
if (! $info || $info[0] !== 180 || $info[1] !== 180) {
    // iOS fills transparency with black: use a solid background.
    imagepng(compose($src, $sw, $sh, 180, 0.88, $bg), $apple, 9);
}
echo "done\n";
