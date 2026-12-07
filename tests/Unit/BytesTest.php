<?php

declare(strict_types=1);

namespace AssetOptimiser\Tests\Unit;

use AssetOptimiser\Support\Bytes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BytesTest extends TestCase
{
    #[DataProvider('sizes')]
    public function test_it_formats_sizes_the_way_a_human_reads_them(int $bytes, string $expected): void
    {
        $this->assertSame($expected, Bytes::human($bytes));
    }

    /**
     * @return array<string, array{0: int, 1: string}>
     */
    public static function sizes(): array
    {
        return [
            'nothing' => [0, '0 B'],
            'under a kilobyte' => [932, '932 B'],
            'exactly one kilobyte' => [1024, '1.0 KB'],
            'a png' => [166841, '163 KB'],
            'a couple of megabytes' => [2314240, '2.2 MB'],
        ];
    }

    public function test_it_reports_the_share_of_bytes_saved(): void
    {
        $this->assertSame(60.0, Bytes::savedPercent(1000, 400));
        $this->assertSame(32.8, Bytes::savedPercent(166841, 112062));
    }

    public function test_a_bigger_output_never_reports_a_negative_saving(): void
    {
        $this->assertSame(0.0, Bytes::savedPercent(1000, 1200));
    }

    public function test_nothing_in_means_nothing_saved(): void
    {
        $this->assertSame(0.0, Bytes::savedPercent(0, 0));
    }
}
