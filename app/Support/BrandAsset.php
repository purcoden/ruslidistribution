<?php

namespace App\Support;

/**
 * URL of a public image with its modification time attached, so a replaced
 * logo shows at once instead of the copy the browser has cached.
 */
final class BrandAsset
{
    public static function url(?string $path): string
    {
        $path = ltrim((string) $path, '/');
        $file = public_path($path);

        return asset($path).(is_file($file) ? '?v='.filemtime($file) : '');
    }
}
