<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class TableNumberingTest extends TestCase
{
    /** Matriks izin bukan tabel data, dan PDF/email memakai tata letak sendiri. */
    private const SKIP = ['users/form.blade.php', 'roles/index.blade.php', 'quotations/pdf.blade.php'];

    public function test_every_data_table_has_a_numbering_column(): void
    {
        $base = dirname(__DIR__, 2).'/resources/views/';
        $checked = 0;

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base)) as $file) {
            $path = (string) $file;
            $relative = str_replace($base, '', str_replace('\\', '/', $path));

            if (! str_ends_with($path, '.blade.php') || in_array($relative, self::SKIP, true) || str_starts_with($relative, 'mail/')) {
                continue;
            }

            $html = (string) file_get_contents($path);
            $tables = substr_count($html, '<table') - substr_count($html, 'role="presentation"');

            if ($tables > 0) {
                $this->assertGreaterThanOrEqual($tables, substr_count($html, '>No.</th>'), "$relative: setiap tabel perlu kolom No.");
                $checked++;
            }
        }

        $this->assertGreaterThan(8, $checked);
    }
}
