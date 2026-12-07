<?php

declare(strict_types=1);

namespace AssetOptimiser\Build;

use AssetOptimiser\Support\Bytes;

final class Row
{
    public const BUILT = 'built';

    public const SKIPPED = 'skipped';

    public const PLANNED = 'planned';

    public const FAILED = 'failed';

    public const KEPT = 'kept';

    /**
     * @param  list<array{format: string, path: string, width: int, height: int, bytes: int}>  $outputs
     */
    private function __construct(
        public readonly string $source,
        public readonly string $status,
        public readonly int $sourceBytes,
        public readonly array $outputs,
        public readonly ?string $error = null,
    ) {
    }

    /**
     * @param  list<array{format: string, path: string, width: int, height: int, bytes: int}>  $outputs
     */
    public static function built(string $source, int $sourceBytes, array $outputs): self
    {
        return new self($source, self::BUILT, $sourceBytes, $outputs);
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    public static function skipped(string $source, array $entry): self
    {
        return new self($source, self::SKIPPED, (int) ($entry['source_bytes'] ?? 0), $entry['outputs'] ?? []);
    }

    /**
     * @param  list<array{format: string, path: string, width: int, height: int, bytes: int}>  $outputs
     */
    public static function planned(string $source, int $sourceBytes, array $outputs): self
    {
        return new self($source, self::PLANNED, $sourceBytes, $outputs);
    }

    public static function kept(string $source, int $sourceBytes): self
    {
        return new self($source, self::KEPT, $sourceBytes, []);
    }

    public static function failed(string $source, int $sourceBytes, string $error): self
    {
        return new self($source, self::FAILED, $sourceBytes, [], $error);
    }

    public function outputBytes(): int
    {
        // A kept file is still downloaded as the original, so it counts as itself.
        if ($this->status === self::KEPT) {
            return $this->sourceBytes;
        }

        return array_sum(array_column($this->outputs, 'bytes'));
    }

    public function savedPercent(): float
    {
        return Bytes::savedPercent($this->sourceBytes, $this->outputBytes());
    }
}
