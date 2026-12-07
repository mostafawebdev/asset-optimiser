<?php

declare(strict_types=1);

namespace AssetOptimiser\Tests\Support;

use GdImage;

trait TempDirectory
{
    private ?string $tempDirectory = null;

    protected function tempDir(): string
    {
        if ($this->tempDirectory === null) {
            $path = sys_get_temp_dir() . '/asset-optimiser-' . bin2hex(random_bytes(6));

            if (! mkdir($path, 0o775, true)) {
                throw new \RuntimeException("Cannot create {$path}");
            }

            $this->tempDirectory = $path;
        }

        return $this->tempDirectory;
    }

    protected function removeTempDir(): void
    {
        if ($this->tempDirectory === null) {
            return;
        }

        $this->delete($this->tempDirectory);
        $this->tempDirectory = null;
    }

    /**
     * A noisy, gradient image so the encoder has something real to compress.
     */
    protected function makeImage(string $path, int $width, int $height, string $format = 'png', bool $alpha = false): void
    {
        $image = imagecreatetruecolor($width, $height);
        $this->paint($image, $width, $height, $alpha);

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0o775, true);
        }

        match ($format) {
            'jpeg' => imagejpeg($image, $path, 92),
            'webp' => imagewebp($image, $path, 90),
            default => imagepng($image, $path),
        };

        imagedestroy($image);
    }

    private function paint(GdImage $image, int $width, int $height, bool $alpha): void
    {
        if ($alpha) {
            // A flat logo on a transparent background: the kind of file that is
            // already tiny as a PNG.
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
            imagealphablending($image, true);
            imagefilledellipse(
                $image,
                (int) ($width / 2),
                (int) ($height / 2),
                (int) ($width * 0.75),
                (int) ($height * 0.75),
                imagecolorallocate($image, 15, 118, 110),
            );

            return;
        }

        for ($y = 0; $y < $height; $y += 4) {
            $shade = (int) (255 * $y / max(1, $height));
            $colour = imagecolorallocate($image, $shade, 80 + ($shade % 120), 200 - (int) ($shade / 2));
            imagefilledrectangle($image, 0, $y, $width, $y + 4, $colour);
        }

        mt_srand(crc32($width . 'x' . $height));

        for ($i = 0; $i < 400; $i++) {
            $colour = imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
            imagefilledellipse($image, mt_rand(0, $width), mt_rand(0, $height), mt_rand(8, 120), mt_rand(8, 120), $colour);
        }
    }

    private function delete(string $path): void
    {
        if (is_file($path) || is_link($path)) {
            unlink($path);

            return;
        }

        if (! is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $this->delete($path . '/' . $entry);
        }

        rmdir($path);
    }
}
