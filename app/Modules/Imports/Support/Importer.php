<?php

namespace App\Modules\Imports\Support;

use App\Models\User;
use App\Modules\Organization\Models\Company;
use Illuminate\Support\Facades\Validator;

/**
 * One kind of import (products, suppliers, customers): its columns, how a file is checked, and how the checked
 * rows are saved. Saving happens in one transaction: everything or nothing.
 */
abstract class Importer
{
    public const TYPES = [
        'products' => ProductImporter::class,
        'suppliers' => SupplierImporter::class,
        'customers' => CustomerImporter::class,
    ];

    public static function make(string $type): self
    {
        abort_unless(isset(self::TYPES[$type]), 404);

        return app(self::TYPES[$type]);
    }

    abstract public function type(): string;

    /** Plural, for headings: "Products". */
    abstract public function label(): string;

    /** Permission needed besides imports.create. */
    abstract public function permission(): string;

    abstract public function indexRoute(): string;

    /**
     * @return array<string, array{0: string, 1: bool, 2: string, 3: string}> key => [header, required, help, example]
     */
    abstract public function columns(): array;

    /**
     * @param  list<array{row: int, values: array<string, string>}>  $rows
     */
    abstract public function check(array $rows, Company $company, User $user): ImportCheck;

    /**
     * Saves what check() prepared. Runs inside a transaction. Returns how many records were created.
     */
    abstract public function import(ImportCheck $check, Company $company, User $user): int;

    public function sheetName(): string
    {
        return $this->label();
    }

    /**
     * Problems in one row, using the column names from the template.
     *
     * @param  array<string, string>  $values
     * @param  array<string, mixed>  $rules
     * @param  array<string, string>  $messages
     * @return list<string>
     */
    protected function validateRow(array $values, array $rules, array $messages = []): array
    {
        $values = array_map(fn ($v) => $v === '' ? null : $v, $values);
        $names = array_map(fn ($c) => $c[0], $this->columns());

        return Validator::make($values, $rules, $messages, $names)->errors()->all();
    }

    protected static function yes(?string $value, bool $default): bool
    {
        $value = mb_strtolower(trim((string) $value));

        return $value === '' ? $default : in_array($value, ['yes', 'y', 'true', '1', 'on'], true);
    }

    protected static function isYesNo(?string $value): bool
    {
        return in_array(mb_strtolower(trim((string) $value)), ['', 'yes', 'y', 'true', '1', 'on', 'no', 'n', 'false', '0', 'off'], true);
    }
}
