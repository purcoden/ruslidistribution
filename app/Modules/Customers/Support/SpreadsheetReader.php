<?php

namespace App\Modules\Customers\Support;

use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Membaca file .xlsx atau .csv menjadi daftar baris berkunci nama kolom.
 * Baris pertama adalah header. Baris kosong dilewati.
 */
final class SpreadsheetReader
{
    public const MAX_ROWS = 2000;

    /** @var array<string, string> alias header => nama kolom baku */
    private const ALIASES = [
        'nama_perusahaan' => 'nama', 'perusahaan' => 'nama', 'company' => 'nama', 'name' => 'nama',
        'tipe' => 'jenis', 'type' => 'jenis',
        'industry' => 'industri',
        'city' => 'kota',
        'address' => 'alamat',
        'nama_pic' => 'pic_nama', 'pic' => 'pic_nama',
        'jabatan' => 'pic_jabatan', 'jabatan_pic' => 'pic_jabatan',
        'telepon' => 'pic_telepon', 'no_telepon' => 'pic_telepon', 'telepon_pic' => 'pic_telepon', 'phone' => 'pic_telepon',
        'whatsapp' => 'pic_whatsapp', 'wa' => 'pic_whatsapp', 'whatsapp_pic' => 'pic_whatsapp',
        'email' => 'pic_email', 'email_pic' => 'pic_email',
    ];

    public const COLUMNS = [
        'nama', 'jenis', 'npwp', 'industri', 'kota', 'alamat', 'tier',
        'pic_nama', 'pic_jabatan', 'pic_telepon', 'pic_whatsapp', 'pic_email',
    ];

    /**
     * @return list<array<string, string>>
     */
    public function read(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());

        $matrix = match ($extension) {
            'xlsx' => $this->readXlsx($file->getRealPath()),
            'csv', 'txt' => $this->readCsv($file->getRealPath()),
            default => throw new InvalidArgumentException('Format file harus .xlsx atau .csv.'),
        };

        return $this->toRows($matrix);
    }

    /**
     * @return list<list<string>>
     */
    private function readXlsx(string $path): array
    {
        $reader = new XlsxReader;
        $matrix = [];

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $matrix[] = array_map(fn ($cell) => $this->cellToString($cell), $row->toArray());

                    if (count($matrix) > self::MAX_ROWS + 1) {
                        break 2;
                    }
                }

                break; // hanya sheet pertama
            }
        } finally {
            $reader->close();
        }

        return $matrix;
    }

    /**
     * @return list<list<string>>
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new InvalidArgumentException('File tidak bisa dibaca.');
        }

        $firstLine = (string) fgets($handle);
        rewind($handle);

        // Hapus BOM UTF-8 dan deteksi pemisah (koma atau titik koma).
        if (str_starts_with($firstLine, "\xEF\xBB\xBF")) {
            fread($handle, 3);
            $firstLine = substr($firstLine, 3);
        }

        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        $matrix = [];

        while (($line = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $matrix[] = array_map(fn ($cell) => $this->cellToString($cell), $line);

            if (count($matrix) > self::MAX_ROWS + 1) {
                break;
            }
        }

        fclose($handle);

        return $matrix;
    }

    /**
     * @param  list<list<string>>  $matrix
     * @return list<array<string, string>>
     */
    private function toRows(array $matrix): array
    {
        if ($matrix === []) {
            throw new InvalidArgumentException('File kosong.');
        }

        $headers = array_map(fn (string $h) => $this->normalizeHeader($h), array_shift($matrix));

        if (! in_array('nama', $headers, true)) {
            throw new InvalidArgumentException('Kolom "nama" tidak ditemukan. Gunakan template yang disediakan.');
        }

        $rows = [];

        foreach ($matrix as $cells) {
            if (count(array_filter($cells, fn (string $c) => $c !== '')) === 0) {
                continue;
            }

            $row = [];

            foreach ($headers as $index => $header) {
                if ($header !== '' && in_array($header, self::COLUMNS, true)) {
                    $row[$header] = $cells[$index] ?? '';
                }
            }

            $rows[] = $row;
        }

        if (count($rows) > self::MAX_ROWS) {
            throw new InvalidArgumentException('Maksimal '.self::MAX_ROWS.' baris per file. Pecah file menjadi beberapa bagian.');
        }

        return $rows;
    }

    private function normalizeHeader(string $header): string
    {
        $key = trim(strtolower($header));
        $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? '';
        $key = trim($key, '_');

        return self::ALIASES[$key] ?? $key;
    }

    private function cellToString(mixed $cell): string
    {
        if ($cell === null) {
            return '';
        }

        if ($cell instanceof \DateTimeInterface) {
            return $cell->format('Y-m-d');
        }

        if (is_float($cell) && floor($cell) === $cell) {
            // Angka dari Excel (misalnya nomor telepon) tanpa notasi ilmiah.
            return number_format($cell, 0, '', '');
        }

        return trim((string) $cell);
    }
}
