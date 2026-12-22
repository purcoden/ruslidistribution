<?php

namespace App\Modules\Labels\Support;

use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\Bin;
use App\Modules\Inventory\Models\StockBatch;
use App\Modules\Labels\Models\LabelTemplate;
use App\Modules\Organization\Models\Company;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

/**
 * Turns items or bins into labels and lays them out on the template's pages.
 */
final class LabelSheet
{
    public const MAX_LABELS = 2000;

    /** @var list<array<string, mixed>> */
    private array $labels = [];

    public function __construct(private readonly LabelTemplate $template, private readonly Company $company) {}

    public function addItem(ProductVariant $variant, ?ProductUnit $unit, ?StockBatch $batch, int $copies): void
    {
        $product = $variant->product;
        $unit ??= $product->units->firstWhere('factor', 1) ?? $product->units->first();
        $factor = (int) ($unit->factor ?? 1);
        $code = $variant->barcodes->firstWhere('unit_id', $unit?->getKey())?->code
            ?? $variant->barcodes->firstWhere('unit_id', $product->units->firstWhere('factor', 1)?->getKey())?->code;
        $kind = $this->template->kind;
        $showPrice = in_array($kind, ['shelf', 'price_tag'], true) || $this->template->show_price;
        $price = $this->shelfPrice($variant) * $factor;

        $label = [
            'name' => $product->name,
            'detail' => $this->detail($product->name, [$variant->optionLabel(), $factor === 1 ? $variant->contentLabel() : null]),
            'sku' => $variant->sku,
            'symbol' => $code ? BarcodeSymbol::for($code) : null,
            'price' => $showPrice ? Money::format($price) : null,
            'unit_price' => $showPrice && $this->template->show_unit_price ? $this->unitPrice($variant, $price, $factor) : null,
            'pack' => $factor > 1 ? "{$unit->name} · {$factor} ".($product->units->firstWhere('factor', 1)->name ?? 'units') : null,
            'batch' => $batch && ($this->template->show_batch || $kind === 'carton') ? $batch->label() : null,
        ];

        $this->push($label, $copies);
    }

    public function addBin(Bin $bin, int $copies = 1): void
    {
        $this->push(['bin' => $bin->code, 'location' => $bin->location->name, 'symbol' => BarcodeSymbol::for($bin->code)], $copies);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function labels(): array
    {
        return $this->labels;
    }

    public function count(): int
    {
        return count($this->labels);
    }

    public function isFull(int $more = 1): bool
    {
        return $this->count() + $more > self::MAX_LABELS;
    }

    public function pdf(int $start = 1, bool $outline = false): DomPdf
    {
        $t = $this->template;
        $perPage = $t->perPage();
        $start = max(1, min($start, $perPage));
        $slots = array_merge(array_fill(0, $start - 1, null), $this->labels);

        $pages = array_map(fn (array $chunk) => array_map(function (?array $label, int $i) use ($t) {
            $column = $i % $t->columns;
            $row = intdiv($i, $t->columns);

            return $label + [
                'left' => $t->margin_left + $column * ($t->label_width + $t->gap_x),
                'top' => $t->margin_top + $row * ($t->label_height + $t->gap_y),
            ];
        }, array_map(fn ($l) => $l ?? ['empty' => true], $chunk), array_keys($chunk)), array_chunk($slots, $perPage));

        // Sizes scale with the label, so one layout serves a 21 mm sticker and a 68 mm price tag.
        $h = $t->label_height;
        $style = [
            'pad' => max(1.2, min(3.5, $h * 0.06)),
            'name' => max(6, min(15, $h * 0.25)),
            'small' => max(5, min(10, $h * 0.18)),
            'price' => max(9, min(34, $h * 0.55)),
            'bar' => max(5, min(16, $h * 0.24)),
            'bin' => max(10, min(40, $h * 0.7)),
        ];

        $nameWidth = ($t->label_width - 2 * $style['pad']) * 72 / 25.4;
        $nameLines = $h < 30 ? 1 : 2;
        $pages = array_map(fn (array $page) => array_map(
            fn (array $label) => isset($label['name']) ? $label + LabelText::fit($label['name'], $nameWidth, $style['name'], $nameLines) : $label,
            $page,
        ), $pages);

        return Pdf::loadView('labels.pdf', ['template' => $t, 'pages' => $pages, 'style' => $style, 'outline' => $outline])
            ->setPaper([0, 0, $t->page_width * 72 / 25.4, $t->page_height * 72 / 25.4]);
    }

    /**
     * @param  array<string, mixed>  $label
     */
    /**
     * Option and size, minus what the product name already says ("… — 600g" needs no "600 g" under it).
     *
     * @param  list<?string>  $parts
     */
    private function detail(string $name, array $parts): string
    {
        $squash = fn (string $text) => mb_strtolower(preg_replace('/\s+/u', '', $text));

        return implode(' · ', array_filter($parts, fn (?string $part) => filled($part) && ! str_contains($squash($name), $squash($part))));
    }

    private function push(array $label, int $copies): void
    {
        for ($i = 0; $i < $copies && ! $this->isFull(); $i++) {
            $this->labels[] = $label;
        }
    }

    /**
     * Shelf prices must show the full price a customer pays, so GST is added when prices are kept excluding it.
     */
    private function shelfPrice(ProductVariant $variant): float
    {
        $price = (float) $variant->price;

        if ($this->company->gst_registered && ! $this->company->prices_include_gst) {
            $price *= 1 + (float) ($variant->product->taxCode->rate ?? 0) / 100;
        }

        return round($price, 2);
    }

    /**
     * "$4.80 per kg", per 100 g / 100 mL below 1 kg / 1 L, per item for multipacks.
     */
    private function unitPrice(ProductVariant $variant, float $price, int $factor): ?string
    {
        $quantity = (float) $variant->content_quantity * $factor;
        if ($quantity <= 0 || $variant->content_unit === null) {
            return null;
        }

        [$base, $big, $small] = match ($variant->content_unit) {
            'g' => [$quantity, 'kg', '100 g'],
            'kg' => [$quantity * 1000, 'kg', '100 g'],
            'ml' => [$quantity, 'L', '100 mL'],
            'l' => [$quantity * 1000, 'L', '100 mL'],
            default => [null, null, null],
        };

        if ($base === null) {
            return $quantity > 1 ? Money::format($price / $quantity).' each' : null;
        }

        return $base >= 1000
            ? Money::format($price / ($base / 1000))." per {$big}"
            : Money::format($price / ($base / 100))." per {$small}";
    }
}
