<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\ProductBarcode;
use RuntimeException;

/**
 * Barcodes for goods without a manufacturer barcode: 13 digits starting with "29", which GS1 keeps for
 * restricted (in-company) use, so they never clash with a real product's barcode. Valid EAN-13 check
 * digit, so they print as EAN-13 or Code 128 and every scanner reads them.
 */
final class InternalBarcode
{
    public static function generate(int $companyId): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $body = '29'.str_pad((string) random_int(0, 9_999_999_999), 10, '0', STR_PAD_LEFT);
            $code = $body.self::checkDigit($body);

            if (! ProductBarcode::query()->where('company_id', $companyId)->where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new RuntimeException('Could not find a free internal barcode.');
    }

    /**
     * EAN-13 / GTIN check digit for the first 12 digits.
     */
    public static function checkDigit(string $twelveDigits): int
    {
        $sum = 0;

        foreach (str_split($twelveDigits) as $i => $digit) {
            $sum += (int) $digit * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10;
    }
}
