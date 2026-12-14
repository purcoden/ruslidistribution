<?php

namespace App\Modules\Quotations\Actions;

use App\Models\User;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\QuotationRuleException;
use App\Support\Enums\QuotationStatus;
use Illuminate\Support\Facades\DB;

/**
 * Revisi bernomor: salinan draft baru dengan nomor {nomor asal}-R{n}. Quotation asal berstatus
 * Digantikan revisi setelah revisinya dikirim (lihat SendQuotation).
 */
final class ReviseQuotation
{
    public function __construct(private readonly SaveQuotation $save) {}

    /**
     * @throws QuotationRuleException
     */
    public function handle(Quotation $source, User $actor): Quotation
    {
        $revisable = [QuotationStatus::Approved, QuotationStatus::Sent, QuotationStatus::Rejected, QuotationStatus::Expired];

        if (! in_array($source->status, $revisable, true)) {
            throw new QuotationRuleException('Hanya quotation yang sudah disetujui/terkirim, ditolak, atau kedaluwarsa yang bisa direvisi.');
        }

        $source->loadMissing('items.section');

        return DB::transaction(function () use ($source, $actor): Quotation {
            $root = $source->parent_id ? Quotation::query()->findOrFail($source->parent_id) : $source;
            $next = (int) Quotation::query()->where('parent_id', $root->getKey())->max('revision_no') + 1;

            $draft = [
                'number' => $root->number.'-R'.$next,
                'parent_id' => $root->getKey(),
                'revision_no' => $next,
                'title' => $source->title,
                'currency' => $source->currency->value,
                'exchange_rate' => $source->exchange_rate,
                'fx_currency' => $source->fx_currency?->value,
                'fx_rate' => $source->fx_rate,
                'fx_extra' => $source->fx_extra,
                'incoterm' => $source->incoterm,
                'incoterm_place' => $source->incoterm_place,
                'pdf_options' => $source->pdf_options,
                'valid_until' => max($source->valid_until->toDateString(), now()->addDays((int) config('crm.quotation.validity_days'))->toDateString()),
                'tax_rate' => $source->tax_rate,
                'discount' => $source->discount,
                'terms' => $source->terms,
                'notes' => $source->notes,
                'opportunity_id' => $source->opportunity_id,
                'rate_inquiry_id' => $source->rate_inquiry_id,
                'items' => $source->items->map(fn ($i) => [
                    'description' => $i->description, 'unit' => $i->unit, 'qty' => $i->qty, 'currency' => $i->currency?->value, 'section' => $i->section?->title,
                    'unit_price' => $i->unit_price, 'unit_cost' => $i->unit_cost,
                ])->all(),
            ];

            return $this->save->handle($actor, $source->customer()->first(), $draft);
        });
    }
}
