<?php

namespace App\Modules\Imports\Support;

/**
 * Result of checking a file: problems per spreadsheet row, what would be created, and a preview.
 */
final class ImportCheck
{
    /** @var array<int, list<string>> row number => problems */
    public array $errors = [];

    /** @var list<array{row: int, title: string, subtitle: ?string, note: ?string}> */
    public array $preview = [];

    /**
     * @param  list<mixed>  $items  prepared records for the importer
     */
    public function __construct(public array $items = []) {}

    public function fail(int $row, string $message): void
    {
        if (! in_array($message, $this->errors[$row] ?? [], true)) {
            $this->errors[$row][] = $message;
        }
    }

    public function ok(): bool
    {
        return $this->errors === [];
    }
}
