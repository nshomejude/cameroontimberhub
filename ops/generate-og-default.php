<?php

/*
 * Generates public/brand/og-default-1200x630.png (default social card).
 * Run: php ops/generate-og-default.php   (requires ext-gd only).
 * Font: DejaVu Sans, shipped with dompdf under vendor/.
 */

$root = dirname(__DIR__);
$out = $root.'/public/brand/og-default-1200x630.png';
$font = $root.'/vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf';
$fontReg = $root.'/vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf';

$w = 1200;
$h = 630;
$img = imagecreatetruecolor($w, $h);
$ivory = imagecolorallocate($img, 0xf4, 0xec, 0xd8);
$green = imagecolorallocate($img, 0x21, 0x36, 0x2b);
imagefilledrectangle($img, 0, 0, $w, $h, $ivory);
imagefilledrectangle($img, 0, 400, $w, $h, $green);

$title = 'Cameroon Timber Hub';
$tagline = 'Verified timber, traded with confidence';

if (is_file($font) && function_exists('imagettftext')) {
    $center = function (string $text, int $size, string $f, int $y, $color) use ($img, $w) {
        $box = imagettfbbox($size, 0, $f, $text);
        $tw = $box[2] - $box[0];
        imagettftext($img, $size, 0, (int) (($w - $tw) / 2), $y, $color, $f, $text);
    };
    $center($title, 64, $font, 230, $green);
    $center($tagline, 30, is_file($fontReg) ? $fontReg : $font, 500, $ivory);
} else {
    imagestring($img, 5, 450, 200, $title, $green);
    imagestring($img, 4, 450, 480, $tagline, $ivory);
}

imagepng($img, $out, 9);
echo "Wrote $out\n";
