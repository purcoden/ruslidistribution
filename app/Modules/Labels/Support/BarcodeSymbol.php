<?php

namespace App\Modules\Labels\Support;

use Picqer\Barcode\Barcode;
use Picqer\Barcode\Types\TypeCode128;
use Picqer\Barcode\Types\TypeEan13;
use Picqer\Barcode\Types\TypeEan8;
use Picqer\Barcode\Types\TypeInterface;
use Picqer\Barcode\Types\TypeUpcA;

/**
 * A barcode as bars for the PDF: retail codes (EAN-13, UPC-A, EAN-8) in their own symbology when the check
 * digit is valid, everything else (bin codes, odd supplier codes) as Code 128. Drawn as boxes, so it prints
 * as sharp vectors at any size.
 */
final class BarcodeSymbol
{
    /**
     * @param  list<array{float, float}>  $bars  [left, width] in modules
     */
    private function __construct(public readonly string $code, public readonly string $type, public readonly int $modules, public readonly array $bars) {}

    public static function for(string $code): ?self
    {
        $code = trim($code);
        if ($code === '' || strlen($code) > 48 || preg_match('/[^\x20-\x7E]/', $code)) {
            return null;
        }

        $types = match (true) {
            ctype_digit($code) && strlen($code) === 13 => ['EAN-13' => new TypeEan13],
            ctype_digit($code) && strlen($code) === 12 => ['UPC-A' => new TypeUpcA],
            ctype_digit($code) && strlen($code) === 8 => ['EAN-8' => new TypeEan8],
            default => [],
        } + ['Code 128' => new TypeCode128];

        /** @var TypeInterface $type */
        foreach ($types as $name => $type) {
            try {
                return self::fromBarcode($code, $name, $type->getBarcode($code));
            } catch (\Throwable) {
                // Wrong check digit: fall through to Code 128.
            }
        }

        return null;
    }

    private static function fromBarcode(string $code, string $type, Barcode $barcode): self
    {
        $bars = [];
        $x = 0;

        foreach ($barcode->getBars() as $bar) {
            if ($bar->isBar() && $bar->getWidth() > 0) {
                $bars[] = [$x, $bar->getWidth()];
            }
            $x += $bar->getWidth();
        }

        return new self($code, $type, $barcode->getWidth(), $bars);
    }

    /**
     * Quiet zone each side, in modules: retail codes need 11 on the left, Code 128 needs 10.
     */
    public function quietZone(): int
    {
        return $this->type === 'Code 128' ? 10 : 11;
    }

    /**
     * Width of one module in mm to fit the space, up to the retail nominal 0.33 mm.
     */
    public function moduleWidth(float $space): float
    {
        return min(0.33, $space / ($this->modules + 2 * $this->quietZone()));
    }
}
