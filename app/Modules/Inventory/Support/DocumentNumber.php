<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Organization\Models\Company;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Gap-free document numbers per company, type and year, e.g. FOOD-PO-2026-00001.
 * Call inside the transaction that saves the document: if it rolls back, the number is not used.
 */
final class DocumentNumber
{
    public const TYPES = [
        'TR' => 'Transfers',
        'ADJ' => 'Adjustments',
        'SC' => 'Stock counts',
        'PO' => 'Purchase orders',
        'GR' => 'Goods receipts',
        'RS' => 'Supplier returns',
        'LC' => 'Import costs',
        'SO' => 'Sales orders',
        'DN' => 'Delivery notes',
        'INV' => 'Tax invoices',
        'CN' => 'Credit notes',
        'RF' => 'Refunds',
        'RC' => 'Payments received',
        'POS' => 'POS sales',
    ];

    public static function next(Company $company, string $type): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Document numbers must be taken inside a transaction.');
        }

        $year = (int) now()->format('Y');
        $key = ['company_id' => $company->id, 'type' => $type, 'year' => $year];

        DB::table('document_sequences')->insertOrIgnore($key + ['last_number' => 0]);
        $number = (int) DB::table('document_sequences')->where($key)->lockForUpdate()->value('last_number') + 1;
        DB::table('document_sequences')->where($key)->update(['last_number' => $number]);

        return self::format($company, $type, $year, $number);
    }

    public static function format(Company $company, string $type, int $year, int $number): string
    {
        return sprintf('%s-%s-%d-%05d', $company->document_prefix ?: $company->code, $type, $year, $number);
    }
}
