<?php

namespace App\Modules\Labels\Models;

use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A label layout: the paper (A4 sticker sheet or one label per page on a roll) and what goes on each label.
 * Sizes are in millimetres.
 */
#[Fillable([
    'name', 'kind', 'paper', 'page_width', 'page_height', 'columns', 'rows', 'label_width', 'label_height',
    'margin_top', 'margin_left', 'gap_x', 'gap_y', 'show_price', 'show_unit_price', 'show_batch', 'active',
])]
class LabelTemplate extends Model
{
    use BelongsToCompany;

    public const KINDS = [
        'shelf' => 'Shelf label',
        'price_tag' => 'Price tag',
        'item' => 'Item sticker',
        'carton' => 'Carton label',
        'bin' => 'Bin label',
    ];

    public const PAPERS = ['sheet' => 'A4 sticker sheet', 'roll' => 'Label roll (one per page)'];

    /** Common A4 sticker sheets, centred on the page. Check the sizes against the box of the sheets you buy. */
    public const SHEETS = [
        'a4-8' => ['A4 · 8 labels (2 × 4) 99.1 × 67.7 mm', 2, 4, 99.1, 67.7, 13.1, 4.65, 2.5, 0],
        'a4-21' => ['A4 · 21 labels (3 × 7) 63.5 × 38.1 mm', 3, 7, 63.5, 38.1, 15.15, 7.25, 2.5, 0],
        'a4-24' => ['A4 · 24 labels (3 × 8) 63.5 × 33.9 mm', 3, 8, 63.5, 33.9, 12.9, 7.25, 2.5, 0],
        'a4-65' => ['A4 · 65 labels (5 × 13) 38.1 × 21.2 mm', 5, 13, 38.1, 21.2, 10.7, 4.75, 2.5, 0],
    ];

    /** Created for every company the first time Labels is opened. */
    private const DEFAULTS = [
        ['Shelf label · A4 21', 'shelf', 'a4-21', true, true, false],
        ['Price tag · A4 8', 'price_tag', 'a4-8', true, false, false],
        ['Item sticker · A4 65', 'item', 'a4-65', false, false, true],
        ['Carton label · A4 8', 'carton', 'a4-8', false, false, true],
        ['Bin label · A4 24', 'bin', 'a4-24', false, false, false],
        ['Item sticker · roll 50 × 25 mm', 'item', null, false, false, true],
    ];

    protected function casts(): array
    {
        return [
            'page_width' => 'float', 'page_height' => 'float', 'label_width' => 'float', 'label_height' => 'float',
            'margin_top' => 'float', 'margin_left' => 'float', 'gap_x' => 'float', 'gap_y' => 'float',
            'columns' => 'integer', 'rows' => 'integer',
            'show_price' => 'boolean', 'show_unit_price' => 'boolean', 'show_batch' => 'boolean', 'active' => 'boolean',
        ];
    }

    public static function ensureDefaults(int $companyId): void
    {
        if (self::query()->where('company_id', $companyId)->exists()) {
            return;
        }

        foreach (self::DEFAULTS as [$name, $kind, $sheet, $price, $unitPrice, $batch]) {
            $template = new self(['name' => $name, 'kind' => $kind, 'show_price' => $price, 'show_unit_price' => $unitPrice, 'show_batch' => $batch]);
            $template->company_id = $companyId;
            $sheet ? $template->applySheet($sheet) : $template->applyRoll(50, 25);
            $template->save();
        }
    }

    public function applySheet(string $key): void
    {
        [, $columns, $rows, $width, $height, $top, $left, $gapX, $gapY] = self::SHEETS[$key];
        $this->fill([
            'paper' => 'sheet', 'page_width' => 210, 'page_height' => 297, 'columns' => $columns, 'rows' => $rows,
            'label_width' => $width, 'label_height' => $height, 'margin_top' => $top, 'margin_left' => $left, 'gap_x' => $gapX, 'gap_y' => $gapY,
        ]);
    }

    public function applyRoll(float $width, float $height): void
    {
        $this->fill([
            'paper' => 'roll', 'page_width' => $width, 'page_height' => $height, 'columns' => 1, 'rows' => 1,
            'label_width' => $width, 'label_height' => $height, 'margin_top' => 0, 'margin_left' => 0, 'gap_x' => 0, 'gap_y' => 0,
        ]);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    public function perPage(): int
    {
        return $this->columns * $this->rows;
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function sizeLabel(): string
    {
        $size = self::mm($this->label_width).' × '.self::mm($this->label_height).' mm';

        return $this->paper === 'roll' ? "Roll · {$size}" : "A4 · {$this->perPage()} per sheet · {$size}";
    }

    /**
     * Does the layout fit on the page?
     */
    public function fitsPage(): bool
    {
        $width = $this->margin_left + $this->columns * $this->label_width + ($this->columns - 1) * $this->gap_x;
        $height = $this->margin_top + $this->rows * $this->label_height + ($this->rows - 1) * $this->gap_y;

        return $width <= $this->page_width + 0.01 && $height <= $this->page_height + 0.01;
    }

    private static function mm(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
