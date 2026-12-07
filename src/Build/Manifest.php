<?php

declare(strict_types=1);

namespace AssetOptimiser\Build;

use RuntimeException;

/**
 * The build's memory: what each source file looked like last time and which
 * hashed files we wrote for it. It is what makes a second run cheap.
 */
final class Manifest
{
    /**
     * @param  array<string, array<string, mixed>>  $entries
     */
    private function __construct(
        private readonly string $path,
        private array $entries,
    ) {
    }

    public static function load(string $path): self
    {
        if (! is_file($path)) {
            return new self($path, []);
        }

        $raw = file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException("Cannot read manifest: {$path}");
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded) || ! isset($decoded['entries']) || ! is_array($decoded['entries'])) {
            throw new RuntimeException("Manifest is not valid JSON: {$path}");
        }

        return new self($path, $decoded['entries']);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function forSource(string $relativePath): ?array
    {
        return $this->entries[$relativePath] ?? null;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    public function remember(string $relativePath, array $entry): void
    {
        $this->entries[$relativePath] = $entry;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->entries;
    }

    public function save(): void
    {
        ksort($this->entries);

        $json = json_encode(
            ['generated_by' => 'asset-optimiser', 'entries' => $this->entries],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        $folder = dirname($this->path);

        if (! is_dir($folder) && ! mkdir($folder, 0o775, true) && ! is_dir($folder)) {
            throw new RuntimeException("Cannot create folder: {$folder}");
        }

        $temporary = $this->path . '.tmp';

        if (file_put_contents($temporary, $json . "\n") === false || ! rename($temporary, $this->path)) {
            throw new RuntimeException("Cannot write manifest: {$this->path}");
        }
    }
}
