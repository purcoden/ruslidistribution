<?php

namespace App\Modules\Tickets\Support;

/** Format durasi untuk layar dan laporan: "2 j 15 m", "35 m", "40 d". */
final class Duration
{
    public static function human(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        if ($seconds < 60) {
            return $seconds.' d';
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return trim(($days ? $days.' hari ' : '').($hours ? $hours.' j ' : '').($minutes || ! ($days || $hours) ? $minutes.' m' : ''));
    }
}
