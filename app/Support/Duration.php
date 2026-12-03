<?php

namespace App\Support;

final class Duration
{
    /** 8040 → "2 h 14 min", 2700 → "45 min", 20 → "moins d'1 min". */
    public static function human(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        $minutes = intdiv($seconds, 60);
        if ($minutes < 1) {
            return 'moins d’1 min';
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return match (true) {
            $hours === 0 => "{$minutes} min",
            $rest === 0 => "{$hours} h",
            default => sprintf('%d h %02d', $hours, $rest),
        };
    }
}
