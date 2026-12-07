<?php

declare(strict_types=1);

namespace AssetOptimiser\Tests\Unit;

use AssetOptimiser\Build\Options;
use AssetOptimiser\Tests\Support\TempDirectory;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class OptionsTest extends TestCase
{
    use TempDirectory;

    protected function tearDown(): void
    {
        $this->removeTempDir();
    }

    public function test_it_fills_in_the_defaults(): void
    {
        $options = Options::fromArray(['src' => $this->tempDir(), 'out' => $this->tempDir() . '/out']);

        $this->assertSame(['webp'], $options->formats);
        $this->assertSame(1920, $options->maxWidth);
        $this->assertSame(1920, $options->maxHeight);
        $this->assertSame(80, $options->quality);
        $this->assertFalse($options->force);
        $this->assertFalse($options->dryRun);
        $this->assertSame($this->tempDir() . '/out/.manifest.json', $options->manifestPath());
    }

    public function test_it_reads_a_list_of_formats(): void
    {
        $options = Options::fromArray([
            'src' => $this->tempDir(),
            'out' => $this->tempDir() . '/out',
            'formats' => ' WebP , AVIF ',
            'max-width' => '1600',
            'quality' => '70',
            'force' => true,
        ]);

        $this->assertSame(['webp', 'avif'], $options->formats);
        $this->assertSame(1600, $options->maxWidth);
        $this->assertSame(70, $options->quality);
        $this->assertTrue($options->force);
    }

    public function test_it_needs_a_source_folder(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Pass the folder to read with --src');

        Options::fromArray(['out' => $this->tempDir() . '/out']);
    }

    public function test_it_rejects_a_source_folder_that_is_not_there(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Source folder not found');

        Options::fromArray(['src' => $this->tempDir() . '/nope', 'out' => $this->tempDir() . '/out']);
    }

    public function test_it_needs_an_output_folder(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Pass the folder to write with --out');

        Options::fromArray(['src' => $this->tempDir()]);
    }

    public function test_it_rejects_an_unknown_format(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown format "gif"');

        Options::fromArray(['src' => $this->tempDir(), 'out' => 'out', 'formats' => 'webp,gif']);
    }

    public function test_it_rejects_a_quality_outside_the_encoder_range(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Quality must be between 1 and 100');

        Options::fromArray(['src' => $this->tempDir(), 'out' => 'out', 'quality' => '101']);
    }

    public function test_it_rejects_a_thumbnail_sized_max_width(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('--max-width must be between 16 and 8000');

        Options::fromArray(['src' => $this->tempDir(), 'out' => 'out', 'max-width' => '8']);
    }

    public function test_the_fingerprint_follows_the_settings_that_change_the_bytes(): void
    {
        $base = ['src' => $this->tempDir(), 'out' => 'out'];

        $first = Options::fromArray($base)->fingerprint();

        $this->assertSame($first, Options::fromArray($base)->fingerprint());
        $this->assertNotSame($first, Options::fromArray($base + ['quality' => '60'])->fingerprint());
        $this->assertNotSame($first, Options::fromArray($base + ['max-width' => '1200'])->fingerprint());
        $this->assertNotSame($first, Options::fromArray($base + ['formats' => 'webp,avif'])->fingerprint());
    }
}
