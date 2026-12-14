<?php

namespace App\Support\Export;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Unduhan Excel (.xlsx) berkop tanpa logo: nama perusahaan, judul, keterangan, lalu tabel. Satu lembar per bagian.
 * Sel selalu ditulis sebagai teks/angka (tidak pernah rumus), jadi aman dari injeksi rumus.
 */
final class XlsxExport
{
    public static function download(Report $report, string $filename, ?ExportKop $kop = null): BinaryFileResponse
    {
        $kop ??= ExportKop::current();
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $options = new Options;
        $widths = [];

        foreach ($report->sections as $i => $section) {
            $cols = max(2, count($section['header']));
            $options->mergeCells(0, 1, $cols - 1, 1, $i);
            $options->mergeCells(0, 2, $cols - 1, 2, $i);
            $options->mergeCells(0, 3, $cols - 1, 3, $i);
            $widths[$i] = $cols;
        }

        $writer = new Writer($options);
        $writer->openToFile($path);

        $bold = new Style(fontBold: true);
        $border = new Border(...array_map(fn ($n) => new BorderPart($n, '98A2B3'), [BorderName::TOP, BorderName::BOTTOM, BorderName::LEFT, BorderName::RIGHT]));
        $head = new Style(fontBold: true, fontColor: 'FFFFFF', backgroundColor: '0A3B1E', shouldWrapText: true, border: $border, cellVerticalAlignment: CellVerticalAlignment::CENTER);
        $cell = new Style(shouldWrapText: true, border: $border, cellVerticalAlignment: CellVerticalAlignment::TOP);
        $names = [];

        foreach ($report->sections as $i => $section) {
            $sheet = $i === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName(self::sheetName($section['sheet'] ?? $section['heading'], $names));

            // Lebar kolom mengikuti isi terpanjang (header dan data), dibatasi agar tidak terlalu lebar.
            $rows = array_map(fn ($r) => array_map(fn ($v) => $v ?? '', array_values($r)), is_array($section['rows']) ? $section['rows'] : iterator_to_array($section['rows'], false));
            $max = array_map('mb_strlen', array_map('strval', $section['header']));

            foreach ($rows as $r) {
                foreach ($r as $c => $v) {
                    $max[$c] = max($max[$c] ?? 0, ...array_map('mb_strlen', explode("\n", is_float($v) ? number_format($v, 2) : (string) $v)));
                }
            }

            foreach ($max as $c => $len) {
                $sheet->setColumnWidth((float) min(60, max(10, round($len * 1.15) + 3)), $c + 1);
            }

            $writer->addRow(self::row([$kop->name], new Style(fontBold: true, fontSize: 16)));
            $writer->addRow(self::row([$kop->group], new Style(fontColor: '475467')));
            $writer->addRow(self::row([mb_strtoupper($report->title)], new Style(fontBold: true, fontSize: 13, cellAlignment: CellAlignment::LEFT)));

            foreach ([...$report->lines, 'Dicetak oleh '.$kop->printedBy.' pada '.$kop->printedAt] as $line) {
                $writer->addRow(self::row([$line], new Style(fontColor: '475467')));
            }

            $writer->addRow(Row::fromValues(['']));
            $writer->addRow(self::row([$section['heading']], $bold));

            if (isset($section['note'])) {
                $writer->addRow(self::row([$section['note']], new Style(fontItalic: true, fontColor: '475467')));
            }

            $writer->addRow(self::row($section['header'], $head));

            foreach ($rows as $row) {
                $writer->addRow(Row::fromValuesWithStyle($row, $cell));
            }
        }

        $writer->close();

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }

    /** @param list<scalar|null> $values */
    private static function row(array $values, Style $style): Row
    {
        return Row::fromValuesWithStyle($values, $style);
    }

    /**
     * Unduhan satu tabel.
     *
     * @param  list<string>  $lines
     * @param  list<string>  $header
     * @param  iterable<list<scalar|null>>  $rows
     */
    public static function table(string $filename, string $title, array $lines, array $header, iterable $rows): BinaryFileResponse
    {
        return self::download(new Report($title, $lines, [Report::table($title, $header, $rows, 'Data')]), $filename);
    }

    /** @param list<string> $used */
    private static function sheetName(string $name, array &$used): string
    {
        $clean = trim((string) preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', ' ', $name)) ?: 'Data';
        $base = mb_substr($clean, 0, 28);
        $final = $base;

        for ($n = 2; in_array(mb_strtolower($final), $used, true); $n++) {
            $final = $base.' '.$n;
        }

        $used[] = mb_strtolower($final);

        return $final;
    }
}
