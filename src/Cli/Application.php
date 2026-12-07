<?php

declare(strict_types=1);

namespace AssetOptimiser\Cli;

use AssetOptimiser\Build\Builder;
use AssetOptimiser\Build\Manifest;
use AssetOptimiser\Build\Options;
use AssetOptimiser\Support\Bytes;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class Application
{
    private const USAGE = <<<'TXT'
asset-optimiser - resize images, convert them, and give them cache-busting names

Usage:
  optimise build --src=<folder> --out=<folder> [options]
  optimise report --out=<folder> [--manifest=<file>]

Options for build:
  --src=<folder>        Folder to read. JPEG, PNG and WebP, searched recursively. (required)
  --out=<folder>        Folder to write. (required)
  --formats=<list>      webp, avif, jpeg - comma separated. Default: webp
  --max-width=<px>      Longest allowed width. Default: 1920
  --max-height=<px>     Longest allowed height. Default: 1920
  --quality=<1-100>     Encoder quality. Default: 80
  --force               Rebuild files the manifest already knows about
  --skip-larger         Keep the original when the conversion is not smaller
  --dry-run             Report what would be written, write nothing
  --manifest=<file>     Default: <out>/.manifest.json

Examples:
  optimise build --src=demo/assets --out=public/img --formats=webp,avif --max-width=1600
  optimise build --src=demo/assets --out=public/img --dry-run
  optimise report --out=public/img
TXT;

    /**
     * @param  resource|null  $stdout
     * @param  resource|null  $stderr
     */
    public function __construct(
        private $stdout = null,
        private $stderr = null,
    ) {
        $this->stdout ??= STDOUT;
        $this->stderr ??= STDERR;
    }

    /**
     * @param  list<string>  $argv
     */
    public function run(array $argv): int
    {
        $arguments = array_slice($argv, 1);
        $command = $arguments[0] ?? 'help';

        try {
            return match ($command) {
                'build' => $this->build(array_slice($arguments, 1)),
                'report' => $this->report(array_slice($arguments, 1)),
                'help', '--help', '-h' => $this->help(),
                default => $this->unknown($command),
            };
        } catch (InvalidArgumentException $exception) {
            $this->line('Error: ' . $exception->getMessage(), true);

            return 2;
        } catch (Throwable $exception) {
            $this->line('Error: ' . $exception->getMessage(), true);

            return 1;
        }
    }

    /**
     * @param  list<string>  $arguments
     */
    private function build(array $arguments): int
    {
        $options = Options::fromArray($this->parse($arguments));
        $report = (new Builder($options))->build();
        $this->line($report->render());

        $totals = $report->totals();

        if ($options->dryRun) {
            $this->line('', false);
            $this->line('Dry run: nothing was written.');
        }

        return $totals['failed'] > 0 ? 1 : 0;
    }

    /**
     * @param  list<string>  $arguments
     */
    private function report(array $arguments): int
    {
        $raw = $this->parse($arguments);
        $out = rtrim((string) ($raw['out'] ?? ''), '/');

        if ($out === '') {
            throw new InvalidArgumentException('Pass --out=<folder> so the manifest can be found');
        }

        $manifest = Manifest::load(isset($raw['manifest']) ? (string) $raw['manifest'] : $out . '/.manifest.json');
        $entries = $manifest->all();

        if ($entries === []) {
            throw new RuntimeException("No build found in {$out}");
        }

        $sourceBytes = 0;
        $outputBytes = 0;

        foreach ($entries as $entry) {
            $sourceBytes += (int) ($entry['source_bytes'] ?? 0);
            $outputBytes += array_sum(array_column($entry['outputs'] ?? [], 'bytes'));
        }

        $this->line(sprintf(
            '%d images, %s in, %s out, %s%% saved',
            count($entries),
            Bytes::human($sourceBytes),
            Bytes::human($outputBytes),
            number_format(Bytes::savedPercent($sourceBytes, $outputBytes), 1),
        ));

        return 0;
    }

    private function help(): int
    {
        $this->line(self::USAGE);

        return 0;
    }

    private function unknown(string $command): int
    {
        $this->line("Unknown command: {$command}", true);
        $this->line('Run "optimise help" for the available commands.');

        return 2;
    }

    /**
     * Turns --key=value, --key value and --flag into an array.
     *
     * @param  list<string>  $arguments
     * @return array<string, string|bool>
     */
    private function parse(array $arguments): array
    {
        $options = [];

        for ($index = 0; $index < count($arguments); $index++) {
            $argument = $arguments[$index];

            if (! str_starts_with($argument, '--')) {
                throw new InvalidArgumentException("Unexpected argument: {$argument}");
            }

            $argument = substr($argument, 2);

            if (str_contains($argument, '=')) {
                [$key, $value] = explode('=', $argument, 2);
                $options[$key] = $value;

                continue;
            }

            $next = $arguments[$index + 1] ?? null;

            if ($next !== null && ! str_starts_with($next, '--')) {
                $options[$argument] = $next;
                $index++;

                continue;
            }

            $options[$argument] = true;
        }

        return $options;
    }

    private function line(string $text, bool $error = false): void
    {
        fwrite($error ? $this->stderr : $this->stdout, $text . "\n");
    }
}
