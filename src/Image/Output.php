<?php

declare(strict_types=1);

namespace AssetOptimiser\Image;

final class Output
{
    public function __construct(
        public readonly string $format,
        public readonly string $relativePath,
        public readonly int $width,
        public readonly int $height,
        public readonly int $bytes,
    ) {
    }

    /**
     * @return array{format: string, path: string, width: int, height: int, bytes: int}
     */
    public function toArray(): array
    {
        return [
            'format' => $this->format,
            'path' => $this->relativePath,
            'width' => $this->width,
            'height' => $this->height,
            'bytes' => $this->bytes,
        ];
    }
}
