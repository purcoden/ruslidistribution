<?php

namespace App\Modules\Sales\Support;

/**
 * Straight-line distance between Australian suburbs, from resources/data/au-postcodes.txt. No outside service involved.
 */
final class Distance
{
    private static ?string $places = null;

    /**
     * Kilometres between two places, or null when one of them isn't known.
     *
     * @param  array{suburb?: ?string, postcode?: ?string}  $from
     * @param  array{suburb?: ?string, postcode?: ?string}  $to
     */
    public static function km(array $from, array $to): ?float
    {
        $a = self::locate($from);
        $b = self::locate($to);
        if (! $a || ! $b) {
            return null;
        }
        [$lat1, $lng1, $lat2, $lng2] = array_map(deg2rad(...), [...$a, ...$b]);
        $h = sin(($lat2 - $lat1) / 2) ** 2 + cos($lat1) * cos($lat2) * sin(($lng2 - $lng1) / 2) ** 2;

        return round(12742 * asin(min(1.0, sqrt($h))), 1);
    }

    /**
     * The suburb, or the middle of its postcode when the name isn't in the list.
     *
     * @param  array{suburb?: ?string, postcode?: ?string}  $place
     * @return array{0: float, 1: float}|null
     */
    public static function locate(array $place): ?array
    {
        $postcode = (string) ($place['postcode'] ?? '');
        if (! preg_match('/^\d{4}$/', $postcode)) {
            return null;
        }
        self::$places ??= "\n".file_get_contents(resource_path('data/au-postcodes.txt'));
        $start = strpos(self::$places, "\n{$postcode}|");
        if ($start === false) {
            return null;
        }
        $line = substr(self::$places, $start + 6, strpos(self::$places, "\n", $start + 1) - $start - 6);

        $suburbs = [];
        foreach (explode('|', $line) as $entry) {
            [$name, $lat, $lng] = explode(',', $entry);
            $suburbs[$name] = [(float) $lat, (float) $lng];
        }
        $name = preg_replace('/[^A-Z]/', '', strtoupper((string) ($place['suburb'] ?? '')));

        return $suburbs[$name] ?? [array_sum(array_column($suburbs, 0)) / count($suburbs), array_sum(array_column($suburbs, 1)) / count($suburbs)];
    }
}
