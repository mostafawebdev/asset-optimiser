<?php

declare(strict_types=1);

namespace AssetOptimiser\Support;

final class Bytes
{
    /**
     * 812 -> "812 B", 1843 -> "1.8 KB", 2314240 -> "2.2 MB".
     */
    public static function human(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }

        $units = ['KB', 'MB', 'GB'];
        $value = $bytes / 1024;
        $unit = 0;

        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }

        return number_format($value, $value >= 100 ? 0 : 1) . ' ' . $units[$unit];
    }

    /**
     * Share of the original bytes that no longer has to be downloaded, 0-100.
     */
    public static function savedPercent(int $before, int $after): float
    {
        if ($before <= 0) {
            return 0.0;
        }

        return round(max(0, $before - $after) / $before * 100, 1);
    }
}
