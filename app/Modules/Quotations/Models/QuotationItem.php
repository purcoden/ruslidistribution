<?php

namespace App\Modules\Quotations\Models;

use App\Modules\Quotations\Support\QuotationCalculator;
use App\Support\Casts\CurrencyCast;
use App\Support\Concerns\BelongsToCompany;
use App\Support\Currency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['section_id', 'position', 'description', 'unit', 'currency', 'qty', 'unit_price', 'unit_cost'])]
class QuotationItem extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['qty' => 'float', 'unit_price' => 'integer', 'unit_cost' => 'integer', 'currency' => CurrencyCast::class];
    }

    /** Jumlah baris dalam mata uang barisnya (satuan terkecil). */
    public function lineTotal(): int
    {
        return (int) round($this->qty * $this->unit_price);
    }

    /** Mata uang baris (kosong = mata uang dokumen). */
    public function lineCurrency(Quotation $quotation): Currency
    {
        return $this->currency ?? $quotation->currency;
    }

    /** Jumlah baris dalam mata uang dokumen (baris asing dikonversi dengan kurs dokumen). */
    public function lineTotalInDocument(Quotation $quotation): int
    {
        $line = $this->lineCurrency($quotation);

        return $line === $quotation->currency ? $this->lineTotal() : app(QuotationCalculator::class)->toBase($this->lineTotal(), $line, $quotation->fxRateFor($line));
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(QuotationSection::class, 'section_id');
    }
}
