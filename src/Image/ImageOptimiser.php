<?php

declare(strict_types=1);

namespace AssetOptimiser\Image;

use AssetOptimiser\Build\Options;
use GdImage;

final class ImageOptimiser
{
    private const READERS = [
        IMAGETYPE_JPEG => 'imagecreatefromjpeg',
        IMAGETYPE_PNG => 'imagecreatefrompng',
        IMAGETYPE_WEBP => 'imagecreatefromwebp',
    ];

    private const EXTENSIONS = ['webp' => 'webp', 'avif' => 'avif', 'jpeg' => 'jpg'];

    public function __construct(private readonly Options $options)
    {
    }

    /**
     * @return list<Output>
     */
    public function run(string $sourcePath, string $relativePath, string $sourceHash): array
    {
        [$width, $height, $type] = $this->describe($sourcePath);
        $image = $this->load($sourcePath, $type);
        $image = $this->resize($image, $width, $height, $targetWidth, $targetHeight);

        $outputs = [];

        foreach ($this->options->formats as $format) {
            $relative = $this->outputPath($relativePath, $format, $sourceHash);
            $absolute = $this->options->output . '/' . $relative;

            if (! is_dir(dirname($absolute)) && ! mkdir(dirname($absolute), 0o775, true) && ! is_dir(dirname($absolute))) {
                throw new OptimiseException("Cannot create folder: " . dirname($absolute));
            }

            $this->encode($image, $format, $absolute);

            $bytes = filesize($absolute);

            if ($bytes === false) {
                throw new OptimiseException("Wrote {$absolute} but cannot read its size back");
            }

            $outputs[] = new Output($format, $relative, $targetWidth, $targetHeight, $bytes);
        }

        imagedestroy($image);

        return $outputs;
    }

    /**
     * The size we would write, without touching the filesystem.
     *
     * @return array{0: int, 1: int}
     */
    public static function fit(int $width, int $height, int $maxWidth, int $maxHeight): array
    {
        $scale = min(1.0, $maxWidth / max(1, $width), $maxHeight / max(1, $height));

        if ($scale >= 1.0) {
            return [$width, $height];
        }

        return [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    public function describe(string $path): array
    {
        $info = @getimagesize($path);

        if ($info === false || ! isset(self::READERS[$info[2]])) {
            throw new OptimiseException('Not a readable JPEG, PNG or WebP image: ' . $path);
        }

        return [$info[0], $info[1], $info[2]];
    }

    private function load(string $path, int $type): GdImage
    {
        $image = @(self::READERS[$type])($path);

        if (! $image instanceof GdImage) {
            throw new OptimiseException('GD could not decode ' . $path);
        }

        return $image;
    }

    private function resize(GdImage $image, int $width, int $height, ?int &$targetWidth, ?int &$targetHeight): GdImage
    {
        [$targetWidth, $targetHeight] = self::fit($width, $height, $this->options->maxWidth, $this->options->maxHeight);

        if ($targetWidth === $width && $targetHeight === $height) {
            return $image;
        }

        $resized = imagecreatetruecolor($targetWidth, $targetHeight);

        // Keep transparency through the resize; without this a PNG logo gets a black box.
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        imagedestroy($image);

        return $resized;
    }

    private function encode(GdImage $image, string $format, string $absolute): void
    {
        if ($format === 'jpeg') {
            // JPEG has no alpha channel, so anything transparent is flattened onto white.
            $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
            imagefilledrectangle($canvas, 0, 0, imagesx($image), imagesy($image), imagecolorallocate($canvas, 255, 255, 255));
            imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

            $written = imagejpeg($canvas, $absolute, $this->options->quality);
            imagedestroy($canvas);

            if (! $written) {
                throw new OptimiseException("Could not write {$absolute}");
            }

            return;
        }

        $written = $format === 'avif'
            ? imageavif($image, $absolute, $this->options->quality)
            : imagewebp($image, $absolute, $this->options->quality);

        if (! $written) {
            throw new OptimiseException("Could not write {$absolute} (is GD built with {$format} support?)");
        }
    }

    private function outputPath(string $relativePath, string $format, string $sourceHash): string
    {
        $folder = dirname($relativePath);
        $name = pathinfo($relativePath, PATHINFO_FILENAME);
        $hash = substr(hash('sha256', $sourceHash . '|' . $this->options->fingerprint() . '|' . $format), 0, 8);
        $file = $name . '.' . $hash . '.' . self::EXTENSIONS[$format];

        return $folder === '.' ? $file : $folder . '/' . $file;
    }
}
