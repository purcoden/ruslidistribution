<?php

namespace App\Modules\Visits\Support;

use Carbon\CarbonImmutable;

/**
 * Waktu kejadian untuk check-in/out yang dikirim setelah offline: dipakai waktu perangkat (occurred_at)
 * selama masuk akal (tidak di masa depan, tidak lebih dari 72 jam lalu); selain itu waktu server.
 */
final class OfflineTime
{
    private const MAX_HOURS = 72;

    /** @param array<string, mixed> $gps */
    public static function resolve(array $gps): CarbonImmutable
    {
        $now = CarbonImmutable::now();

        if (empty($gps['offline']) || ! filled($gps['occurred_at'] ?? null)) {
            return $now;
        }

        try {
            $at = CarbonImmutable::parse($gps['occurred_at']);
        } catch (\Throwable) {
            return $now;
        }

        // Perangkat mengirim ISO UTC ("...Z"); simpan dalam zona waktu aplikasi seperti waktu server.
        return $at->gt($now->addMinutes(5)) || $at->lt($now->subHours(self::MAX_HOURS)) ? $now : $at->setTimezone(config('app.timezone'));
    }

    /** @param array<string, mixed> $gps */
    public static function wasOffline(array $gps): bool
    {
        return self::resolve($gps)->diffInMinutes(CarbonImmutable::now(), true) > 10 && ! empty($gps['offline']);
    }
}
