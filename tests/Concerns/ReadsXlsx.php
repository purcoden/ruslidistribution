<?php

namespace Tests\Concerns;

use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

trait ReadsXlsx
{
    /**
     * Baca unduhan .xlsx menjadi daftar lembar: nama lembar => baris (nilai sel).
     *
     * @return array<string, list<list<mixed>>>
     */
    protected function xlsxSheets(TestResponse $response): array
    {
        $base = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $base);

        $copy = tempnam(sys_get_temp_dir(), 'rd').'.xlsx';
        copy($base->getFile()->getPathname(), $copy);
        $sheets = [];
        $reader = new Reader;
        $reader->open($copy);

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = array_map(fn ($c) => $c instanceof \DateTimeInterface ? $c->format('Y-m-d H:i:s') : $c, $row->toArray());
            }
        }

        $reader->close();
        @unlink($copy);

        return $sheets;
    }

    /**
     * Baris tabel (mulai dari baris header) di lembar pertama, tanpa baris kop.
     *
     * @return list<list<mixed>>
     */
    protected function xlsxTable(TestResponse $response, string $firstHeaderCell, int $sheet = 0): array
    {
        $rows = array_values($this->xlsxSheets($response))[$sheet];
        $start = collect($rows)->search(fn ($r) => ($r[0] ?? null) === $firstHeaderCell);
        $this->assertNotFalse($start, 'Baris header "'.$firstHeaderCell.'" tidak ditemukan.');

        return array_slice($rows, $start);
    }

    /** Seluruh isi sel semua lembar sebagai satu teks (untuk assertContains). */
    protected function xlsxText(TestResponse $response): string
    {
        return collect($this->xlsxSheets($response))->flatten()->implode('|');
    }

    protected function assertXlsxDownload(TestResponse $response): void
    {
        $response->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }
}
