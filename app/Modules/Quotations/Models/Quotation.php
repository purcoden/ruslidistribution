<?php

namespace App\Modules\Quotations\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Customers\Models\Customer;
use App\Modules\Organization\Models\Branch;
use App\Modules\Pipeline\Models\Opportunity;
use App\Support\Casts\CurrencyCast;
use App\Support\Concerns\BelongsToCompany;
use App\Support\Currency;
use App\Support\Enums\QuotationStatus;
use Database\Factories\QuotationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Perubahan status hanya lewat Action di App\Modules\Quotations\Actions.
 * Angka (subtotal, pajak, total, biaya, margin) selalu dihitung server dari item.
 */
#[Fillable(['branch_id', 'customer_id', 'opportunity_id', 'rate_inquiry_id', 'owner_id', 'parent_id', 'revision_no', 'title', 'incoterm', 'incoterm_place', 'currency', 'exchange_rate', 'fx_currency', 'fx_extra', 'fx_rate', 'pdf_options', 'valid_until', 'tax_rate', 'discount', 'terms', 'notes'])]
class Quotation extends Model
{
    /** @use HasFactory<QuotationFactory> */
    use Auditable, BelongsToCompany, HasFactory;

    protected $attributes = ['status' => 'draft', 'currency' => 'IDR', 'exchange_rate' => 1, 'tax_rate' => 0, 'discount' => 0, 'revision_no' => 0];

    protected static function newFactory(): QuotationFactory
    {
        return QuotationFactory::new();
    }

    protected function casts(): array
    {
        return [
            'status' => QuotationStatus::class,
            'currency' => CurrencyCast::class,
            'exchange_rate' => 'float',
            'fx_currency' => CurrencyCast::class,
            'fx_rate' => 'float',
            'fx_extra' => 'array',
            'pdf_options' => 'array',
            'subtotal_fx' => 'integer',
            'revision_no' => 'integer',
            'valid_until' => 'date',
            'tax_rate' => 'float',
            'margin_pct' => 'float',
            'approved_at' => 'datetime',
            'sent_at' => 'datetime',
            'decided_at' => 'datetime',
            'discount' => 'integer',
            'subtotal' => 'integer',
            'tax' => 'integer',
            'total' => 'integer',
            'cost' => 'integer',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function rateInquiry(): BelongsTo
    {
        return $this->belongsTo(RateInquiry::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('revision_no');
    }

    /** Nilai dalam Rupiah untuk pipeline dan laporan. */
    public function totalInIdr(): int
    {
        return $this->currency->toIdr($this->total, $this->exchange_rate);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(QuotationSection::class)->orderBy('position');
    }

    /** Opsi tampilan PDF; bawaan mengikuti mockup. */
    public function pdfOption(string $key): bool
    {
        $defaults = ['section_subtotals' => true, 'combined_total' => true, 'hide_unit_prices' => false, 'signature' => true];

        return (bool) (($this->pdf_options ?? [])[$key] ?? $defaults[$key] ?? false);
    }

    /** Baris yang memakai mata uang asing? */
    public function hasForeignLines(): bool
    {
        return $this->fx_currency !== null && ($this->subtotal_fx > 0 || ! empty($this->fx_extra));
    }

    /** Kurs ke mata uang dokumen untuk satu mata uang asing (utama atau tambahan). */
    public function fxRateFor(Currency $currency): float
    {
        return $currency === $this->fx_currency ? (float) $this->fx_rate : (float) (($this->fx_extra ?? [])[$currency->value] ?? 0);
    }

    /**
     * Ringkasan per mata uang asing dari baris-barisnya: jumlah asli (satuan terkecil), kurs, dan nilai dalam mata uang dokumen.
     *
     * @return list<array{currency: Currency, minor: int, rate: float, base: int}>
     */
    public function foreignTotals(): array
    {
        return $this->items->filter(fn ($i) => $i->lineCurrency($this) !== $this->currency)
            ->groupBy(fn ($i) => $i->lineCurrency($this)->value)
            ->map(fn ($rows, $code) => [
                'currency' => Currency::from($code), 'minor' => (int) $rows->sum(fn ($i) => $i->lineTotal()),
                'rate' => $this->fxRateFor(Currency::from($code)), 'base' => (int) $rows->sum(fn ($i) => $i->lineTotalInDocument($this)),
            ])->values()->all();
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class)->orderBy('position');
    }

    public function isEditable(): bool
    {
        return $this->status === QuotationStatus::Draft;
    }

    public function isExpired(): bool
    {
        return $this->valid_until->endOfDay()->isPast();
    }
}
