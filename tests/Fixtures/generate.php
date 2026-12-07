<?php

declare(strict_types=1);

/**
 * Regenerates the demo images in demo/assets. The pictures are synthetic on
 * purpose: a real photo would be nicer to look at but nobody has to license
 * this repo.
 *
 *   php tests/Fixtures/generate.php
 */

require __DIR__ . '/../bootstrap.php';

$root = dirname(__DIR__, 2) . '/demo/assets';

/** @var array<string, array{0: int, 1: int, 2: string}> $images */
$images = [
    'hero-gradient.png' => [2400, 1600, 'png'],
    'product-shot.jpg' => [1800, 1200, 'jpeg'],
    'brand/logo-mark.png' => [128, 128, 'png'],
];

foreach ($images as $name => [$width, $height, $format]) {
    $path = $root . '/' . $name;

    if (! is_dir(dirname($path))) {
        mkdir(dirname($path), 0o775, true);
    }

    $image = imagecreatetruecolor($width, $height);

    if ($format === 'png' && str_contains($name, 'logo')) {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagealphablending($image, true);
        imagefilledellipse($image, $width / 2, $height / 2, 96, 96, imagecolorallocate($image, 15, 118, 110));
        imagefilledellipse($image, $width / 2, $height / 2, 44, 44, imagecolorallocatealpha($image, 255, 255, 255, 40));
    } else {
        for ($y = 0; $y < $height; $y += 3) {
            $ratio = $y / $height;
            imagefilledrectangle($image, 0, $y, $width, $y + 3, imagecolorallocate(
                $image,
                (int) (14 + 40 * $ratio),
                (int) (116 - 60 * $ratio),
                (int) (144 + 60 * $ratio),
            ));
        }

        mt_srand(crc32($name));

        for ($i = 0; $i < 900; $i++) {
            imagefilledellipse(
                $image,
                mt_rand(0, $width),
                mt_rand(0, $height),
                mt_rand(10, 260),
                mt_rand(10, 260),
                imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)),
            );
        }

        imagestring($image, 5, 40, 40, 'demo asset', imagecolorallocate($image, 255, 255, 255));
    }

    match ($format) {
        'jpeg' => imagejpeg($image, $path, 92),
        default => imagepng($image, $path),
    };

    imagedestroy($image);

    printf("%-24s %4dx%-4d %s\n", $name, $width, $height, number_format(filesize($path) / 1024, 1) . ' KB');
}
