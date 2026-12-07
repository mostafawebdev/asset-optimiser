<?php

declare(strict_types=1);

namespace AssetOptimiser\Tests\Unit;

use AssetOptimiser\Build\Options;
use AssetOptimiser\Image\ImageOptimiser;
use AssetOptimiser\Image\OptimiseException;
use AssetOptimiser\Tests\Support\TempDirectory;
use GdImage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImageOptimiserTest extends TestCase
{
    use TempDirectory;

    protected function tearDown(): void
    {
        $this->removeTempDir();
    }

    /**
     * @return array<string, array{0: int, 1: int, 2: int, 3: int, 4: array{0: int, 1: int}}>
     */
    public static function fits(): array
    {
        return [
            'landscape hits the width' => [2400, 1600, 1200, 1920, [1200, 800]],
            'portrait hits the height' => [1000, 3000, 1920, 1500, [500, 1500]],
            'small images are left alone' => [100, 100, 1920, 1920, [100, 100]],
            'square inside the box' => [800, 800, 400, 400, [400, 400]],
        ];
    }

    /**
     * @param  array{0: int, 1: int}  $expected
     */
    #[DataProvider('fits')]
    public function test_it_fits_an_image_inside_the_box_without_stretching(
        int $width,
        int $height,
        int $maxWidth,
        int $maxHeight,
        array $expected,
    ): void {
        $this->assertSame($expected, ImageOptimiser::fit($width, $height, $maxWidth, $maxHeight));
    }

    public function test_it_writes_a_resized_webp_and_reports_what_it_did(): void
    {
        $source = $this->tempDir() . '/src/photo.png';
        $this->makeImage($source, 1200, 800);

        $outputs = $this->optimiser(['max-width' => '600'])->run($source, 'photo.png', 'abc');

        $this->assertCount(1, $outputs);
        $this->assertSame('webp', $outputs[0]->format);
        $this->assertSame(600, $outputs[0]->width);
        $this->assertSame(400, $outputs[0]->height);
        $this->assertFileExists($this->tempDir() . '/out/' . $outputs[0]->relativePath);
        $this->assertSame(filesize($this->tempDir() . '/out/' . $outputs[0]->relativePath), $outputs[0]->bytes);
        $this->assertMatchesRegularExpression('/^photo\.[0-9a-f]{8}\.webp$/', $outputs[0]->relativePath);
    }

    public function test_it_does_not_blow_up_a_small_image(): void
    {
        $source = $this->tempDir() . '/src/logo.png';
        $this->makeImage($source, 96, 96, 'png', true);

        $outputs = $this->optimiser(['max-width' => '1920'])->run($source, 'logo.png', 'abc');

        $this->assertSame(96, $outputs[0]->width);
        $this->assertSame(96, $outputs[0]->height);
    }

    public function test_it_writes_one_file_per_requested_format(): void
    {
        $source = $this->tempDir() . '/src/photo.png';
        $this->makeImage($source, 400, 300);

        $outputs = $this->optimiser(['formats' => 'webp,avif,jpeg'])->run($source, 'photo.png', 'abc');

        $this->assertSame(['webp', 'avif', 'jpeg'], array_column($outputs, 'format'));
        $this->assertStringEndsWith('.webp', $outputs[0]->relativePath);
        $this->assertStringEndsWith('.avif', $outputs[1]->relativePath);
        $this->assertStringEndsWith('.jpg', $outputs[2]->relativePath);
    }

    public function test_it_keeps_the_folder_structure(): void
    {
        $source = $this->tempDir() . '/src/brand/logo.png';
        $this->makeImage($source, 64, 64);

        $outputs = $this->optimiser()->run($source, 'brand/logo.png', 'abc');

        $this->assertStringStartsWith('brand/', $outputs[0]->relativePath);
    }

    public function test_a_converted_photo_is_smaller_than_the_png_it_came_from(): void
    {
        $source = $this->tempDir() . '/src/photo.png';
        $this->makeImage($source, 1600, 1000);

        $outputs = $this->optimiser(['max-width' => '1600', 'quality' => '78'])->run($source, 'photo.png', 'abc');

        $this->assertLessThan(filesize($source), $outputs[0]->bytes);
    }

    public function test_transparency_is_flattened_onto_white_for_jpeg(): void
    {
        $source = $this->tempDir() . '/src/logo.png';
        $this->makeImage($source, 40, 40, 'png', true);

        $outputs = $this->optimiser(['formats' => 'jpeg'])->run($source, 'logo.png', 'abc');
        $written = imagecreatefromjpeg($this->tempDir() . '/out/' . $outputs[0]->relativePath);

        $this->assertInstanceOf(GdImage::class, $written);

        $pixel = imagecolorat($written, 0, 0);
        $red = ($pixel >> 16) & 0xFF;
        $green = ($pixel >> 8) & 0xFF;
        $blue = $pixel & 0xFF;

        // JPEG is lossy, so "white" lands around 250-255 rather than exactly 255.
        $this->assertGreaterThan(240, $red, 'the transparent corner should be white, not black');
        $this->assertGreaterThan(240, $green);
        $this->assertGreaterThan(240, $blue);
    }

    public function test_the_hash_in_the_name_changes_when_the_settings_change(): void
    {
        $source = $this->tempDir() . '/src/photo.png';
        $this->makeImage($source, 300, 200);

        $before = $this->optimiser(['quality' => '80'])->run($source, 'photo.png', 'abc')[0]->relativePath;
        $after = $this->optimiser(['quality' => '60'])->run($source, 'photo.png', 'abc')[0]->relativePath;

        $this->assertNotSame($before, $after);
    }

    public function test_it_refuses_a_file_that_is_not_an_image(): void
    {
        $source = $this->tempDir() . '/src/broken.png';
        mkdir(dirname($source), 0o775, true);
        file_put_contents($source, 'this is not a png');

        $this->expectException(OptimiseException::class);
        $this->expectExceptionMessage('Not a readable JPEG, PNG or WebP image');

        $this->optimiser()->run($source, 'broken.png', 'abc');
    }

    /**
     * @param  array<string, string>  $overrides
     */
    private function optimiser(array $overrides = []): ImageOptimiser
    {
        $options = Options::fromArray($overrides + [
            'src' => $this->tempDir() . '/src',
            'out' => $this->tempDir() . '/out',
        ]);

        return new ImageOptimiser($options);
    }
}
