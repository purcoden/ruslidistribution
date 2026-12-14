<?php

namespace App\Modules\Visits\Support;

final class Geo
{
    private const EARTH_RADIUS_M = 6_371_008.8;

    /**
     * Jarak lingkaran besar (Haversine) dalam meter.
     */
    public static function distanceM(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1.0, sqrt($a)));
    }
}
