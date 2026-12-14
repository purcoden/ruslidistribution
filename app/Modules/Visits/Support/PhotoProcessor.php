<?php

namespace App\Modules\Visits\Support;

use Carbon\CarbonImmutable;
use GdImage;
use Illuminate\Http\UploadedFile;

/**
 * Memeriksa foto bukti kunjungan, membuang metadata (EXIF) dengan menggambar ulang,
 * mengecilkannya, lalu menempelkan cap waktu dan koordinat dari server.
 */
final class PhotoProcessor
{
    private const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp'];

    private const MAX_PIXELS = 40_000_000;

    private const MIN_EDGE = 240;

    /**
     * @return array{jpeg: string, taken_at: ?CarbonImmutable}
     *
     * @throws VisitRuleException
     */
    public function process(UploadedFile $file, string $watermark): array
    {
        if (! $file->isValid() || $file->getSize() === false || $file->getSize() > config('crm.visits.photo_max_kb') * 1024) {
            throw new VisitRuleException('Foto tidak valid atau terlalu besar (maksimal '.(int) (config('crm.visits.photo_max_kb') / 1024).' MB).', 'photo');
        }

        $path = $file->getRealPath();
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        if (! in_array($mime, self::ALLOWED_MIME, true)) {
            throw new VisitRuleException('Foto harus berformat JPEG, PNG, atau WebP.', 'photo');
        }

        $size = @getimagesize($path);

        if ($size === false || $size[0] * $size[1] > self::MAX_PIXELS || min($size[0], $size[1]) < self::MIN_EDGE) {
            throw new VisitRuleException('Resolusi foto tidak sesuai. Ambil ulang foto dengan kamera.', 'photo');
        }

        $takenAt = $mime === 'image/jpeg' ? $this->exifTakenAt($path) : null;

        $source = @imagecreatefromstring((string) file_get_contents($path));

        if (! $source instanceof GdImage) {
            throw new VisitRuleException('Foto rusak atau tidak bisa dibaca.', 'photo');
        }

        $image = $this->resize($source);
        $this->stamp($image, $watermark);

        ob_start();
        imagejpeg($image, null, 80);
        $jpeg = (string) ob_get_clean();

        return ['jpeg' => $jpeg, 'taken_at' => $takenAt];
    }

    private function exifTakenAt(string $path): ?CarbonImmutable
    {
        if (! function_exists('exif_read_data')) {
            return null;
        }

        $exif = @exif_read_data($path, 'EXIF');
        $raw = is_array($exif) ? ($exif['DateTimeOriginal'] ?? $exif['DateTimeDigitized'] ?? null) : null;

        if (! is_string($raw) || ! preg_match('/^\d{4}:\d{2}:\d{2} \d{2}:\d{2}:\d{2}$/', $raw)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y:m:d H:i:s', $raw, config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }

    private function resize(GdImage $source): GdImage
    {
        $w = imagesx($source);
        $h = imagesy($source);
        $edge = (int) config('crm.visits.photo_max_edge_px');
        $scale = min(1, $edge / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        // Kanvas baru: tidak membawa EXIF, profil warna, atau data tersembunyi dari berkas asli.
        $canvas = imagecreatetruecolor($nw, $nh);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $canvas;
    }

    private function stamp(GdImage $image, string $text): void
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $font = $this->font();
        $fontSize = max(10, (int) round($w / 48));
        $pad = (int) round($fontSize * 0.6);
        $lines = array_values(array_filter(explode("\n", $text), 'strlen'));
        $lineHeight = $font ? (int) round($fontSize * 1.5) : 16;
        $barHeight = $pad * 2 + $lineHeight * count($lines);

        imagealphablending($image, true);
        imagefilledrectangle($image, 0, $h - $barHeight, $w, $h, imagecolorallocatealpha($image, 0, 0, 0, 40));
        $white = imagecolorallocate($image, 255, 255, 255);

        foreach ($lines as $i => $line) {
            $y = $h - $barHeight + $pad + $lineHeight * $i;

            if ($font) {
                imagettftext($image, $fontSize, 0, $pad, $y + $fontSize, $white, $font, $line);
            } else {
                imagestring($image, 4, $pad, $y, $line, $white);
            }
        }
    }

    private function font(): ?string
    {
        foreach (config('crm.visits.watermark_fonts', []) as $candidate) {
            if (is_readable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
