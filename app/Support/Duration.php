<?php

namespace App\Support;

/** One way to show durations (the old catalogue had 1h20 / 55 min / 1:45:00 / ?). */
final class Duration
{
    /** 4800 -> "1 h 20 min", 300 -> "5 min", null/0 -> "" */
    public static function human(?int $seconds): string
    {
        if (! $seconds) {
            return '';
        }

        $minutes = (int) round($seconds / 60);

        return $minutes >= 60
            ? sprintf('%d h %02d min', intdiv($minutes, 60), $minutes % 60)
            : max(1, $minutes).' min';
    }

    /** 754 -> "12:34", 3725 -> "1:02:05" */
    public static function clock(?int $seconds): string
    {
        if ($seconds === null) {
            return '';
        }

        return $seconds >= 3600
            ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60)
            : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }
}
