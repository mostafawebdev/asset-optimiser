<?php

declare(strict_types=1);

namespace AssetOptimiser\Build;

use InvalidArgumentException;

final class Options
{
    public const FORMATS = ['webp', 'avif', 'jpeg'];

    private const DEFAULT_MAX_WIDTH = 1920;

    private const DEFAULT_MAX_HEIGHT = 1920;

    private const DEFAULT_QUALITY = 80;

    /**
     * @param  list<string>  $formats
     */
    public function __construct(
        public readonly string $source,
        public readonly string $output,
        public readonly array $formats = ['webp'],
        public readonly int $maxWidth = self::DEFAULT_MAX_WIDTH,
        public readonly int $maxHeight = self::DEFAULT_MAX_HEIGHT,
        public readonly int $quality = self::DEFAULT_QUALITY,
        public readonly bool $force = false,
        public readonly bool $dryRun = false,
        public readonly bool $skipLarger = false,
        public readonly ?string $manifest = null,
    ) {
        $this->validate();
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        $source = rtrim((string) ($raw['src'] ?? ''), '/');
        $output = rtrim((string) ($raw['out'] ?? ''), '/');

        if ($source === '') {
            throw new InvalidArgumentException('Pass the folder to read with --src=/path/to/images');
        }

        if ($output === '') {
            throw new InvalidArgumentException('Pass the folder to write with --out=/path/to/output');
        }

        if (! is_dir($source)) {
            throw new InvalidArgumentException("Source folder not found: {$source}");
        }

        $formats = array_values(array_filter(array_map(
            static fn (string $format): string => strtolower(trim($format)),
            explode(',', (string) ($raw['formats'] ?? 'webp')),
        )));

        if ($formats === []) {
            throw new InvalidArgumentException('Pass at least one format in --formats (webp, avif, jpeg)');
        }

        return new self(
            source: $source,
            output: $output,
            formats: $formats,
            maxWidth: self::intOption($raw, 'max-width', self::DEFAULT_MAX_WIDTH),
            maxHeight: self::intOption($raw, 'max-height', self::DEFAULT_MAX_HEIGHT),
            quality: self::intOption($raw, 'quality', self::DEFAULT_QUALITY),
            force: (bool) ($raw['force'] ?? false),
            dryRun: (bool) ($raw['dry-run'] ?? false),
            skipLarger: (bool) ($raw['skip-larger'] ?? false),
            manifest: isset($raw['manifest']) && $raw['manifest'] !== '' ? (string) $raw['manifest'] : null,
        );
    }

    /**
     * A short hash of everything that changes the bytes we write. It goes into
     * the output filename, so changing the quality renames the file instead of
     * leaving a stale copy in someone's browser cache.
     */
    public function fingerprint(): string
    {
        return substr(hash('sha256', implode('|', [
            $this->maxWidth,
            $this->maxHeight,
            $this->quality,
            implode(',', $this->formats),
            PHP_VERSION,
        ])), 0, 10);
    }

    public function manifestPath(): string
    {
        return $this->manifest ?? $this->output . '/.manifest.json';
    }

    private function validate(): void
    {
        foreach ($this->formats as $format) {
            if (! in_array($format, self::FORMATS, true)) {
                throw new InvalidArgumentException(
                    "Unknown format \"{$format}\". Use any of: " . implode(', ', self::FORMATS)
                );
            }
        }

        if ($this->quality < 1 || $this->quality > 100) {
            throw new InvalidArgumentException('Quality must be between 1 and 100');
        }

        foreach (['maxWidth' => $this->maxWidth, 'maxHeight' => $this->maxHeight] as $name => $value) {
            if ($value < 16 || $value > 8000) {
                throw new InvalidArgumentException(
                    '--' . strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $name)) . ' must be between 16 and 8000'
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private static function intOption(array $raw, string $key, int $default): int
    {
        if (! isset($raw[$key]) || $raw[$key] === true) {
            return $default;
        }

        if (! is_numeric($raw[$key])) {
            throw new InvalidArgumentException("--{$key} needs a number, got \"" . (string) $raw[$key] . '"');
        }

        return (int) $raw[$key];
    }
}
