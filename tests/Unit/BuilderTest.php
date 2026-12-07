<?php

declare(strict_types=1);

namespace AssetOptimiser\Tests\Unit;

use AssetOptimiser\Build\Builder;
use AssetOptimiser\Build\Manifest;
use AssetOptimiser\Build\Options;
use AssetOptimiser\Build\Row;
use AssetOptimiser\Tests\Support\TempDirectory;
use PHPUnit\Framework\TestCase;

final class BuilderTest extends TestCase
{
    use TempDirectory;

    protected function tearDown(): void
    {
        $this->removeTempDir();
    }

    public function test_it_builds_every_image_in_every_folder(): void
    {
        $this->makeImage($this->tempDir() . '/src/hero.png', 1200, 800);
        $this->makeImage($this->tempDir() . '/src/brand/logo.png', 64, 64);
        file_put_contents($this->tempDir() . '/src/notes.txt', 'not an image');

        $report = $this->builder(['max-width' => '800'])->build();

        $this->assertSame(2, count($report->rows()));
        $this->assertSame(2, $report->count(Row::BUILT));
        $this->assertSame(['brand/logo.png', 'hero.png'], array_map(static fn (Row $row): string => $row->source, $report->rows()));

        $totals = $report->totals();

        $this->assertSame(2, $totals['images']);
        $this->assertSame(2, $totals['outputs']);
        $this->assertGreaterThan(0, $totals['saved_bytes']);
        $this->assertSame(0, $totals['failed']);
        $this->assertFileExists($this->tempDir() . '/out/.manifest.json');
    }

    public function test_the_manifest_knows_what_it_wrote(): void
    {
        $this->makeImage($this->tempDir() . '/src/hero.png', 800, 600);

        $this->builder()->build();

        $entry = Manifest::load($this->tempDir() . '/out/.manifest.json')->forSource('hero.png');

        $this->assertNotNull($entry);
        $this->assertFileExists($this->tempDir() . '/out/' . $entry['outputs'][0]['path']);
    }

    public function test_a_second_run_skips_what_has_not_changed(): void
    {
        $this->makeImage($this->tempDir() . '/src/hero.png', 800, 600);

        $this->builder()->build();
        $second = $this->builder()->build();

        $this->assertSame(1, $second->count(Row::SKIPPED));
        $this->assertSame(0, $second->count(Row::BUILT));
    }

    public function test_force_rebuilds_even_when_nothing_changed(): void
    {
        $this->makeImage($this->tempDir() . '/src/hero.png', 800, 600);

        $this->builder()->build();
        $forced = $this->builder(['force' => true])->build();

        $this->assertSame(1, $forced->count(Row::BUILT));
    }

    public function test_a_changed_source_file_is_rebuilt(): void
    {
        $this->makeImage($this->tempDir() . '/src/hero.png', 800, 600);

        $this->builder()->build();
        $this->makeImage($this->tempDir() . '/src/hero.png', 820, 600);
        $report = $this->builder()->build();

        $this->assertSame(1, $report->count(Row::BUILT));
    }

    public function test_a_dry_run_writes_nothing_but_reports_the_plan(): void
    {
        $this->makeImage($this->tempDir() . '/src/hero.png', 2400, 1600);

        $report = $this->builder(['dry-run' => true, 'max-width' => '1200'])->build();
        $row = $report->rows()[0];

        $this->assertSame(Row::PLANNED, $row->status);
        $this->assertSame(1200, $row->outputs[0]['width']);
        $this->assertSame(800, $row->outputs[0]['height']);
        $this->assertDirectoryDoesNotExist($this->tempDir() . '/out');
    }

    public function test_one_broken_file_does_not_stop_the_others(): void
    {
        $this->makeImage($this->tempDir() . '/src/hero.png', 800, 600);
        file_put_contents($this->tempDir() . '/src/broken.png', 'not a png at all');

        $report = $this->builder()->build();

        $this->assertSame(1, $report->count(Row::BUILT));
        $this->assertSame(1, $report->count(Row::FAILED));
        $this->assertSame(1, $report->totals()['failed']);
        $this->assertStringContainsString('Failed: broken.png', $report->render());
    }

    public function test_it_keeps_the_original_when_the_conversion_is_bigger(): void
    {
        // A flat logo on transparency is already tiny as a PNG; WebP makes it bigger.
        $this->makeImage($this->tempDir() . '/src/dot.png', 96, 96, 'png', true);

        $report = $this->builder(['skip-larger' => true, 'quality' => '95'])->build();
        $row = $report->rows()[0];

        $this->assertSame(Row::KEPT, $row->status);
        $this->assertSame($row->sourceBytes, $row->outputBytes());
        $this->assertSame(0, $report->totals()['outputs']);

        $entry = Manifest::load($this->tempDir() . '/out/.manifest.json')->forSource('dot.png');
        $this->assertTrue($entry['kept']);
        $this->assertSame([], $entry['outputs']);

        // A kept file is not rebuilt on the next run.
        $this->assertSame(1, $this->builder(['skip-larger' => true, 'quality' => '95'])->build()->count(Row::SKIPPED));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function builder(array $overrides = []): Builder
    {
        $options = Options::fromArray($overrides + [
            'src' => $this->tempDir() . '/src',
            'out' => $this->tempDir() . '/out',
        ]);

        return new Builder($options);
    }
}
