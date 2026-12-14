<?php

namespace Tests\Concerns;

use Illuminate\Http\UploadedFile;

trait MakesPhotos
{
    protected function photo(int $width = 800, int $height = 600, ?string $exifTakenAt = null): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 90, 140, 200));
        ob_start();
        imagejpeg($image, null, 85);
        $jpeg = (string) ob_get_clean();

        if ($exifTakenAt !== null) {
            $jpeg = $this->withExifDate($jpeg, $exifTakenAt);
        }

        $path = tempnam(sys_get_temp_dir(), 'ph');
        file_put_contents($path, $jpeg);

        return new UploadedFile($path, 'camera.jpg', 'image/jpeg', null, true);
    }

    protected function textFile(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'tx');
        file_put_contents($path, '<?php echo 1;');

        return new UploadedFile($path, 'camera.jpg', 'image/jpeg', null, true);
    }

    /**
     * Sisipkan segmen EXIF (DateTimeOriginal) tepat setelah SOI.
     */
    private function withExifDate(string $jpeg, string $date): string
    {
        $value = $date."\0";

        // TIFF little-endian: IFD0 berisi pointer ExifIFD; ExifIFD berisi DateTimeOriginal (0x9003).
        $tiff = 'II'.pack('v', 42).pack('V', 8)
            .pack('v', 1).pack('v', 0x8769).pack('v', 4).pack('V', 1).pack('V', 26).pack('V', 0)
            .pack('v', 1).pack('v', 0x9003).pack('v', 2).pack('V', strlen($value)).pack('V', 44).pack('V', 0)
            .$value;

        $payload = "Exif\0\0".$tiff;
        $segment = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

        return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
    }
}
