<?php

declare(strict_types=1);

namespace AssetOptimiser\Tests\Unit;

use AssetOptimiser\Build\Manifest;
use AssetOptimiser\Tests\Support\TempDirectory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ManifestTest extends TestCase
{
    use TempDirectory;

    protected function tearDown(): void
    {
        $this->removeTempDir();
    }

    public function test_a_manifest_that_does_not_exist_yet_is_empty(): void
    {
        $manifest = Manifest::load($this->tempDir() . '/.manifest.json');

        $this->assertSame([], $manifest->all());
        $this->assertNull($manifest->forSource('photo.png'));
    }

    public function test_entries_survive_a_save_and_a_load(): void
    {
        $path = $this->tempDir() . '/.manifest.json';
        $manifest = Manifest::load($path);
        $manifest->remember('photo.png', [
            'source_hash' => 'abc',
            'fingerprint' => 'def',
            'source_bytes' => 1200,
            'outputs' => [['format' => 'webp', 'path' => 'photo.1a2b3c4d.webp', 'width' => 600, 'height' => 400, 'bytes' => 300]],
        ]);
        $manifest->save();

        $reloaded = Manifest::load($path);

        $this->assertSame('abc', $reloaded->forSource('photo.png')['source_hash']);
        $this->assertSame(300, $reloaded->forSource('photo.png')['outputs'][0]['bytes']);
    }

    public function test_it_writes_readable_json_sorted_by_source(): void
    {
        $path = $this->tempDir() . '/.manifest.json';
        $manifest = Manifest::load($path);
        $manifest->remember('zebra.png', ['source_hash' => 'z']);
        $manifest->remember('apple.png', ['source_hash' => 'a']);
        $manifest->save();

        $raw = (string) file_get_contents($path);

        $this->assertStringContainsString("\n    \"entries\"", $raw);
        $this->assertLessThan(strpos($raw, 'zebra.png'), strpos($raw, 'apple.png'));
    }

    public function test_it_creates_the_folder_it_writes_into(): void
    {
        $path = $this->tempDir() . '/deep/nested/.manifest.json';
        Manifest::load($path)->save();

        $this->assertFileExists($path);
    }

    public function test_it_refuses_a_manifest_it_cannot_parse(): void
    {
        $path = $this->tempDir() . '/.manifest.json';
        file_put_contents($path, '{"entries": ');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Manifest is not valid JSON');

        Manifest::load($path);
    }
}
