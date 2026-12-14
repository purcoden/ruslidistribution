<?php

namespace App\Modules\Recruitment\Support;

use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

/**
 * Membaca teks dari CV (PDF dan DOCX) di server kita sendiri. CV hasil scan atau format yang tidak
 * terbaca mengembalikan null, dan kandidatnya diberi tanda "perlu cek manual".
 */
final class CvTextExtractor
{
    public const MAX_CHARS = 60000;

    private const MIN_CHARS = 40;

    public const EXTENSIONS = ['pdf', 'doc', 'docx'];

    public function extract(string $path, string $extension): ?string
    {
        try {
            $text = match (mb_strtolower($extension)) {
                'pdf' => (new Parser)->parseFile($path)->getText(),
                'docx' => $this->docx($path),
                default => null,
            };
        } catch (Throwable) {
            return null;
        }

        if ($text === null) {
            return null;
        }

        $text = trim((string) preg_replace('/[ \t]+/u', ' ', preg_replace('/\R{3,}/u', "\n\n", str_replace("\0", '', $text))));

        return mb_strlen($text) < self::MIN_CHARS ? null : mb_substr($text, 0, self::MAX_CHARS);
    }

    private function docx(string $path): ?string
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return null;
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xml === false) {
            return null;
        }

        $xml = preg_replace(['/<\/w:p>/', '/<w:tab\/>/', '/<w:br\/>/'], ["\n", ' ', "\n"], $xml);

        return html_entity_decode(strip_tags((string) $xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
