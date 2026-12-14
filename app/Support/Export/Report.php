<?php

namespace App\Support\Export;

/**
 * Isi sebuah laporan yang netral terhadap format: judul, keterangan periode/filter, dan beberapa bagian tabel.
 * Dari objek yang sama dibuat PDF (berkop + logo) maupun Excel (berkop tanpa logo).
 */
final class Report
{
    /**
     * @param  list<string>  $lines  keterangan di bawah judul (periode, filter)
     * @param  list<array{heading: string, header: list<string>, rows: iterable<list<scalar|null>>, sheet?: string, note?: string}>  $sections
     */
    public function __construct(
        public readonly string $title,
        public readonly array $lines,
        public readonly array $sections,
        public readonly bool $landscape = false,
    ) {}

    /**
     * @param  list<string>  $header
     * @param  iterable<list<scalar|null>>  $rows
     * @return array{heading: string, header: list<string>, rows: iterable<list<scalar|null>>, sheet?: string, note?: string}
     */
    public static function table(string $heading, array $header, iterable $rows, ?string $sheet = null, ?string $note = null): array
    {
        return array_filter(['heading' => $heading, 'header' => $header, 'rows' => $rows, 'sheet' => $sheet, 'note' => $note], fn ($v) => $v !== null);
    }

    /**
     * Bagian ringkasan dua kolom (keterangan, nilai).
     *
     * @param  list<array{0: string, 1: scalar|null}>  $pairs
     * @return array{heading: string, header: list<string>, rows: iterable<list<scalar|null>>, sheet?: string, note?: string}
     */
    public static function summary(string $heading, array $pairs, string $sheet = 'Ringkasan'): array
    {
        return self::table($heading, ['Keterangan', 'Nilai'], $pairs, $sheet);
    }
}
