<?php

declare(strict_types=1);

namespace AssetOptimiser\Build;

use AssetOptimiser\Image\ImageOptimiser;
use AssetOptimiser\Image\OptimiseException;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class Builder
{
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    private ImageOptimiser $optimiser;

    public function __construct(
        private readonly Options $options,
        ?ImageOptimiser $optimiser = null,
    ) {
        $this->optimiser = $optimiser ?? new ImageOptimiser($options);
    }

    public function build(): Report
    {
        $manifest = Manifest::load($this->options->manifestPath());
        $report = new Report();
        $fingerprint = $this->options->fingerprint();

        foreach ($this->sources() as $relative => $absolute) {
            $sourceBytes = (int) filesize($absolute);
            $sourceHash = (string) hash_file('sha256', $absolute);
            $known = $manifest->forSource($relative);

            if (! $this->options->force
                && $known !== null
                && ($known['source_hash'] ?? null) === $sourceHash
                && ($known['fingerprint'] ?? null) === $fingerprint
                && $this->entryIsCurrent($known)
            ) {
                $report->add(Row::skipped($relative, $known));

                continue;
            }

            if ($this->options->dryRun) {
                $report->add(Row::planned($relative, $sourceBytes, $this->plan($absolute, $relative, $sourceHash)));

                continue;
            }

            try {
                $outputs = $this->optimiser->run($absolute, $relative, $sourceHash);
            } catch (OptimiseException $exception) {
                $report->add(Row::failed($relative, $sourceBytes, $exception->getMessage()));

                continue;
            }

            $serialised = array_map(static fn ($output): array => $output->toArray(), $outputs);

            if ($this->options->skipLarger && array_sum(array_column($serialised, 'bytes')) >= $sourceBytes) {
                foreach ($serialised as $output) {
                    @unlink($this->options->output . '/' . $output['path']);
                }

                $manifest->remember($relative, [
                    'source_hash' => $sourceHash,
                    'fingerprint' => $fingerprint,
                    'source_bytes' => $sourceBytes,
                    'kept' => true,
                    'outputs' => [],
                ]);

                $report->add(Row::kept($relative, $sourceBytes));

                continue;
            }

            $manifest->remember($relative, [
                'source_hash' => $sourceHash,
                'fingerprint' => $fingerprint,
                'source_bytes' => $sourceBytes,
                'outputs' => $serialised,
            ]);

            $report->add(Row::built($relative, $sourceBytes, $serialised));
        }

        if (! $this->options->dryRun) {
            $manifest->save();
        }

        return $report;
    }

    /**
     * What a build would write, with the real target sizes but no files.
     *
     * @return list<array{format: string, path: string, width: int, height: int, bytes: int}>
     */
    private function plan(string $absolute, string $relative, string $sourceHash): array
    {
        [$width, $height] = $this->optimiser->describe($absolute);
        [$targetWidth, $targetHeight] = ImageOptimiser::fit($width, $height, $this->options->maxWidth, $this->options->maxHeight);
        $folder = dirname($relative);
        $name = pathinfo($relative, PATHINFO_FILENAME);
        $plan = [];

        foreach ($this->options->formats as $format) {
            $hash = substr(hash('sha256', $sourceHash . '|' . $this->options->fingerprint() . '|' . $format), 0, 8);
            $extension = ['webp' => 'webp', 'avif' => 'avif', 'jpeg' => 'jpg'][$format];
            $file = $name . '.' . $hash . '.' . $extension;

            $plan[] = [
                'format' => $format,
                'path' => $folder === '.' ? $file : $folder . '/' . $file,
                'width' => $targetWidth,
                'height' => $targetHeight,
                'bytes' => 0,
            ];
        }

        return $plan;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function entryIsCurrent(array $entry): bool
    {
        if (($entry['kept'] ?? false) === true) {
            return true;
        }

        $outputs = $entry['outputs'] ?? [];

        if ($outputs === []) {
            return false;
        }

        foreach ($outputs as $output) {
            if (! isset($output['path']) || ! is_file($this->options->output . '/' . $output['path'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, string> relative path => absolute path, sorted
     */
    private function sources(): array
    {
        $sources = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->options->source, FilesystemIterator::SKIP_DOTS)
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            if (! in_array(strtolower($file->getExtension()), self::EXTENSIONS, true)) {
                continue;
            }

            $absolute = $file->getPathname();
            $relative = ltrim(substr($absolute, strlen(rtrim($this->options->source, '/'))), '/');
            $sources[$relative] = $absolute;
        }

        ksort($sources);

        return $sources;
    }
}
