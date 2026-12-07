<?php

declare(strict_types=1);

namespace AssetOptimiser\Build;

use AssetOptimiser\Support\Bytes;

final class Report
{
    /** @var list<Row> */
    private array $rows = [];

    public function add(Row $row): void
    {
        $this->rows[] = $row;
    }

    /**
     * @return list<Row>
     */
    public function rows(): array
    {
        return $this->rows;
    }

    public function count(string $status): int
    {
        return count(array_filter($this->rows, static fn (Row $row): bool => $row->status === $status));
    }

    /**
     * @return array{images: int, outputs: int, source_bytes: int, output_bytes: int, saved_bytes: int, saved_percent: float, failed: int}
     */
    public function totals(): array
    {
        $sources = 0;
        $outputs = 0;
        $sourceBytes = 0;
        $outputBytes = 0;

        foreach ($this->rows as $row) {
            if ($row->status === Row::FAILED) {
                continue;
            }

            $sources++;
            $outputs += count($row->outputs);
            $sourceBytes += $row->sourceBytes;
            $outputBytes += $row->outputBytes();
        }

        return [
            'images' => $sources,
            'outputs' => $outputs,
            'source_bytes' => $sourceBytes,
            'output_bytes' => $outputBytes,
            'saved_bytes' => max(0, $sourceBytes - $outputBytes),
            'saved_percent' => Bytes::savedPercent($sourceBytes, $outputBytes),
            'failed' => $this->count(Row::FAILED),
        ];
    }

    public function render(): string
    {
        $table = [];

        foreach ($this->rows as $row) {
            $known = ! in_array($row->status, [Row::FAILED, Row::PLANNED], true);

            $table[] = [
                $row->source,
                $row->status,
                Bytes::human($row->sourceBytes),
                $known ? Bytes::human($row->outputBytes()) : '-',
                $known ? number_format($row->savedPercent(), 1) . '%' : '-',
            ];
        }

        $lines = $this->table(['Source', 'Status', 'Before', 'After', 'Saved'], $table);
        $totals = $this->totals();

        $planned = $this->count(Row::PLANNED);

        if ($planned > 0) {
            $lines[] = '';
            $lines[] = sprintf(
                '%d images would become %d files (%s to read). Nothing has been written yet.',
                $planned,
                $totals['outputs'],
                Bytes::human($totals['source_bytes']),
            );
        } elseif ($totals['images'] > 0) {
            $lines[] = '';
            $lines[] = sprintf(
                '%d images (%d built, %d unchanged, %d kept as they were) into %d files: %s in, %s out, %s%% smaller.',
                $totals['images'],
                $this->count(Row::BUILT) + $this->count(Row::PLANNED),
                $this->count(Row::SKIPPED),
                $this->count(Row::KEPT),
                $totals['outputs'],
                Bytes::human($totals['source_bytes']),
                Bytes::human($totals['output_bytes']),
                number_format($totals['saved_percent'], 1),
            );
        }

        foreach ($this->rows as $row) {
            if ($row->error !== null) {
                $lines[] = 'Failed: ' . $row->source . ' - ' . $row->error;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     * @return list<string>
     */
    private function table(array $headers, array $rows): array
    {
        $widths = array_map('strlen', $headers);

        foreach ($rows as $row) {
            foreach ($row as $index => $cell) {
                $widths[$index] = max($widths[$index], strlen($cell));
            }
        }

        $format = static function (array $cells) use ($widths): string {
            $parts = [];

            foreach ($cells as $index => $cell) {
                $parts[] = $index >= 2
                    ? str_pad($cell, $widths[$index], ' ', STR_PAD_LEFT)
                    : str_pad($cell, $widths[$index]);
            }

            return rtrim(implode('  ', $parts));
        };

        $lines = [$format($headers)];
        $lines[] = $format(array_map(static fn (int $width): string => str_repeat('-', $width), $widths));

        foreach ($rows as $row) {
            $lines[] = $format($row);
        }

        return $lines;
    }
}
