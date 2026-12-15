<?php

namespace App\Modules\Imports\Support;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;

/**
 * Reads the rows of an uploaded .xlsx or .csv file and writes blank templates. Headers are matched loosely
 * ("Product name", "product_name" and "PRODUCT NAME *" are the same column).
 */
final class Spreadsheet
{
    public const MAX_ROWS = 1000;

    public static function key(string $header): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(trim($header))), '_');
    }

    /**
     * @param  array<string, array{0: string, 1: bool, 2: string, 3: string}>  $columns  key => [header, required, help, example]
     * @return list<array{row: int, values: array<string, string>}> data rows with their spreadsheet row number
     */
    public static function read(string $path, string $extension, array $columns, string $sheetName): array
    {
        $reader = $extension === 'csv' ? new CsvReader(self::csvOptions($path)) : new XlsxReader;
        $reader->open($path);

        try {
            $sheet = null;
            foreach ($reader->getSheetIterator() as $candidate) {
                $sheet ??= $candidate;
                if (strcasecmp($candidate->getName(), $sheetName) === 0) {
                    $sheet = $candidate;
                    break;
                }
            }

            $lookup = [];
            foreach ($columns as $key => [$header]) {
                $lookup[self::key($header)] = $key;
                $lookup[$key] = $key;
            }

            $map = null;
            $rows = [];
            $number = 0;

            foreach ($sheet?->getRowIterator() ?? [] as $row) {
                $number++;
                $cells = array_map(self::text(...), $row->toArray());

                if ($map === null) {
                    $map = [];
                    foreach ($cells as $i => $header) {
                        if (isset($lookup[self::key($header)])) {
                            $map[$i] = $lookup[self::key($header)];
                        }
                    }
                    if ($map === []) {
                        throw new RuntimeException('The first row must hold the column names from the template.');
                    }

                    continue;
                }

                $values = array_fill_keys(array_keys($columns), '');
                foreach ($map as $i => $key) {
                    $values[$key] = $cells[$i] ?? '';
                }

                if (implode('', $values) === '') {
                    continue;
                }

                if (count($rows) >= self::MAX_ROWS) {
                    throw new RuntimeException('Import at most '.self::MAX_ROWS.' rows at a time. Split the file and import it in parts.');
                }

                $rows[] = ['row' => $number, 'values' => $values];
            }

            if ($map === null) {
                throw new RuntimeException('The file is empty.');
            }

            return $rows;
        } finally {
            $reader->close();
        }
    }

    /**
     * @param  array<string, array{0: string, 1: bool, 2: string, 3: string}>  $columns
     */
    public static function template(array $columns, string $sheetName, string $format): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.'.$format;
        $headers = array_map(fn ($c) => $c[0], array_values($columns));

        if ($format === 'csv') {
            $writer = new CsvWriter;
            $writer->openToFile($path);
            $writer->addRow(Row::fromValues($headers));
            $writer->close();

            return $path;
        }

        $bold = (new Style)->setFontBold();
        $writer = new XlsxWriter;
        $writer->getOptions()->setColumnWidth(24, ...range(1, max(4, count($headers))));
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName($sheetName);
        $writer->addRow(Row::fromValues($headers, $bold));

        $writer->addNewSheetAndMakeItCurrent()->setName('Example');
        $writer->addRow(Row::fromValues($headers, $bold));
        $writer->addRow(Row::fromValues(array_map(fn ($c) => $c[3], array_values($columns))));

        $writer->addNewSheetAndMakeItCurrent()->setName('Instructions');
        $writer->addRow(Row::fromValues(['Column', 'Required', 'What to enter'], $bold));
        foreach ($columns as [$header, $required, $help]) {
            $writer->addRow(Row::fromValues([$header, $required ? 'Yes' : '', $help]));
        }
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(["Fill in the “{$sheetName}” sheet, one row per line. The Example sheet is not imported.", '', '']));
        $writer->close();

        return $path;
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            is_float($value) => rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.'),
            is_bool($value) => $value ? 'yes' : 'no',
            default => trim((string) $value),
        };
    }

    /**
     * Excel saves "CSV" in Windows-1252 and "CSV UTF-8" with a byte order mark; both work. Semicolons are used by
     * Excel in some regions.
     */
    private static function csvOptions(string $path): CsvOptions
    {
        $options = new CsvOptions;
        $sample = (string) file_get_contents($path, length: 65536);

        if (! mb_check_encoding($sample, 'UTF-8')) {
            $options->ENCODING = 'Windows-1252';
        }

        $firstLine = strtok($sample, "\n") ?: '';
        if (substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
            $options->FIELD_DELIMITER = ';';
        }

        return $options;
    }
}
