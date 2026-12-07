<?php

declare(strict_types=1);

namespace AssetOptimiser\Tests\Unit;

use AssetOptimiser\Cli\Application;
use AssetOptimiser\Tests\Support\TempDirectory;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    use TempDirectory;

    protected function tearDown(): void
    {
        $this->removeTempDir();
    }

    public function test_help_lists_the_commands(): void
    {
        [$code, $output] = $this->runCli(['optimise', 'help']);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('optimise build --src=<folder>', $output);
        $this->assertStringContainsString('--skip-larger', $output);
    }

    public function test_an_unknown_command_is_an_error(): void
    {
        [$code, $output] = $this->runCli(['optimise', 'shrink']);

        $this->assertSame(2, $code);
        $this->assertStringContainsString('Unknown command: shrink', $output);
    }

    public function test_a_build_without_a_source_is_a_usage_error(): void
    {
        [$code, $output] = $this->runCli(['optimise', 'build', '--out=' . $this->tempDir() . '/out']);

        $this->assertSame(2, $code);
        $this->assertStringContainsString('Error: Pass the folder to read with --src', $output);
    }

    public function test_a_build_prints_a_table_and_the_savings(): void
    {
        $this->makeImage($this->tempDir() . '/src/hero.png', 1600, 1000);

        [$code, $output] = $this->runCli([
            'optimise', 'build',
            '--src=' . $this->tempDir() . '/src',
            '--out=' . $this->tempDir() . '/out',
            '--max-width=800',
        ]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Source', $output);
        $this->assertStringContainsString('hero.png', $output);
        $this->assertStringContainsString('1 images (1 built', $output);
    }

    public function test_a_dry_run_says_it_wrote_nothing(): void
    {
        $this->makeImage($this->tempDir() . '/src/hero.png', 800, 600);

        [$code, $output] = $this->runCli([
            'optimise', 'build',
            '--src=' . $this->tempDir() . '/src',
            '--out=' . $this->tempDir() . '/out',
            '--dry-run',
        ]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Dry run: nothing was written.', $output);
    }

    public function test_a_failed_image_makes_the_run_exit_non_zero(): void
    {
        mkdir($this->tempDir() . '/src', 0o775, true);
        file_put_contents($this->tempDir() . '/src/broken.png', 'nope');

        [$code, $output] = $this->runCli([
            'optimise', 'build',
            '--src=' . $this->tempDir() . '/src',
            '--out=' . $this->tempDir() . '/out',
        ]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Failed: broken.png', $output);
    }

    public function test_report_reads_back_what_the_build_wrote(): void
    {
        $this->makeImage($this->tempDir() . '/src/hero.png', 1200, 800);

        $this->runCli([
            'optimise', 'build',
            '--src=' . $this->tempDir() . '/src',
            '--out=' . $this->tempDir() . '/out',
            '--max-width=600',
        ]);

        [$code, $output] = $this->runCli(['optimise', 'report', '--out=' . $this->tempDir() . '/out']);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('1 images', $output);
        $this->assertStringContainsString('% saved', $output);
    }

    public function test_report_on_an_empty_folder_is_an_error(): void
    {
        [$code, $output] = $this->runCli(['optimise', 'report', '--out=' . $this->tempDir() . '/out']);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('No build found', $output);
    }

    /**
     * @param  list<string>  $argv
     * @return array{0: int, 1: string}
     */
    private function runCli(array $argv): array
    {
        $stdout = fopen('php://memory', 'w+');
        $stderr = fopen('php://memory', 'w+');

        $code = (new Application($stdout, $stderr))->run($argv);

        rewind($stdout);
        rewind($stderr);

        $output = (string) stream_get_contents($stdout) . (string) stream_get_contents($stderr);

        fclose($stdout);
        fclose($stderr);

        return [$code, $output];
    }
}
