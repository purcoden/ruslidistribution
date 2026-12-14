<?php

namespace App\Modules\Quotations\Actions;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\RateInquiry;
use App\Modules\Quotations\Support\QuotationCalculator;
use App\Modules\Quotations\Support\QuotationRuleException;
use App\Support\CompanyContext;
use App\Support\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Membuat atau mengubah draft quotation beserta itemnya. Nomor dibuat sekali, berurutan per perusahaan per bulan.
 */
final class SaveQuotation
{
    public function __construct(private readonly QuotationCalculator $calculator, private readonly CompanyContext $context) {}

    /**
     * @param  array{number?: string, incoterm?: ?string, incoterm_place?: ?string, fx_currency?: ?string, fx_rate?: mixed, pdf_options?: ?array<string, bool>, title: string, currency?: string, exchange_rate?: mixed, parent_id?: ?int, revision_no?: int, valid_until: mixed, tax_rate: mixed, discount?: mixed, terms?: ?string, notes?: ?string, opportunity_id?: mixed, rate_inquiry_id?: mixed, items: list<array<string, mixed>>}  $input
     *
     * @throws QuotationRuleException
     */
    public function handle(User $actor, Customer $customer, array $input, ?Quotation $existing = null): Quotation
    {
        if ($existing && ! $existing->isEditable()) {
            throw new QuotationRuleException('Quotation hanya bisa diubah selagi berstatus draft.');
        }

        $opportunityId = filled($input['opportunity_id'] ?? null) ? (int) $input['opportunity_id'] : null;
        if ($opportunityId !== null) {
            $opportunity = Opportunity::query()->find($opportunityId);
            if (! $opportunity || (int) $opportunity->customer_id !== (int) $customer->getKey()) {
                throw new QuotationRuleException('Opportunity tidak cocok dengan customer ini.', 'opportunity_id');
            }
        }

        $inquiryId = filled($input['rate_inquiry_id'] ?? null) ? (int) $input['rate_inquiry_id'] : null;
        if ($inquiryId !== null) {
            $inquiry = RateInquiry::query()->find($inquiryId);
            if (! $inquiry || (int) $inquiry->customer_id !== (int) $customer->getKey()) {
                throw new QuotationRuleException('Rate inquiry tidak cocok dengan customer ini.', 'rate_inquiry_id');
            }
        }

        $currency = Currency::from($input['currency'] ?? 'IDR');

        if (! $currency->isBase() && (float) ($input['exchange_rate'] ?? 0) <= 0) {
            throw new QuotationRuleException('Isi kurs ke Rupiah untuk mata uang '.$currency->value.'.', 'exchange_rate');
        }

        // Baris berbeda mata uang hanya untuk dokumen Rupiah dengan satu mata uang asing dan kurs.
        $fx = $currency->isBase() && filled($input['fx_currency'] ?? null) ? Currency::from($input['fx_currency']) : null;
        $fxRate = $fx ? (float) ($input['fx_rate'] ?? 0) : 0.0;

        if ($fx !== null && $fxRate <= 0) {
            throw new QuotationRuleException('Isi kurs '.$fx->value.' ke Rupiah.', 'fx_rate');
        }

        $extra = [];
        foreach ($currency->isBase() ? (array) ($input['fx_extra'] ?? []) : [] as $code => $rate) {
            $c = Currency::tryFrom((string) $code);

            if ($c === null || $c->isBase() || $c === $fx) {
                continue;
            }

            if ((float) $rate <= 0) {
                throw new QuotationRuleException('Isi kurs '.$c->value.' ke Rupiah.', 'fx_extra');
            }

            $extra[$c->value] = (float) $rate;
        }

        $items = array_values(array_map(function (array $item) use ($currency): array {
            // Mata uang yang sama dengan dokumen disimpan sebagai kosong.
            $item['currency'] = filled($item['currency'] ?? null) && $item['currency'] !== $currency->value ? $item['currency'] : null;

            return $item;
        }, $input['items']));

        $totals = $this->calculator->calculate($items, (int) ($input['discount'] ?? 0), (float) $input['tax_rate'], $currency, $fx, $fxRate, $extra);

        return DB::transaction(function () use ($actor, $customer, $input, $existing, $opportunityId, $inquiryId, $items, $totals, $currency, $fx, $fxRate, $extra): Quotation {
            $quotation = $existing ?? new Quotation;

            $quotation->fill([
                'branch_id' => $customer->branch_id,
                'customer_id' => $customer->getKey(),
                'opportunity_id' => $opportunityId,
                'rate_inquiry_id' => $inquiryId,
                'owner_id' => $existing?->owner_id ?? $actor->getKey(),
                'title' => $input['title'],
                'valid_until' => CarbonImmutable::parse($input['valid_until'])->toDateString(),
                'tax_rate' => (float) $input['tax_rate'],
                'currency' => $currency,
                'exchange_rate' => $currency->isBase() ? 1 : (float) ($input['exchange_rate'] ?? 0),
                'parent_id' => $existing?->parent_id ?? ($input['parent_id'] ?? null),
                'revision_no' => $existing?->revision_no ?? ($input['revision_no'] ?? 0),
                'incoterm' => filled($input['incoterm'] ?? null) ? mb_strtoupper($input['incoterm']) : null,
                'incoterm_place' => $input['incoterm_place'] ?? null,
                'fx_currency' => $fx,
                'fx_rate' => $fxRate,
                'fx_extra' => $extra ?: null,
                'pdf_options' => $input['pdf_options'] ?? null,
                'terms' => $input['terms'] ?? null,
                'notes' => $input['notes'] ?? null,
            ])->forceFill(array_diff_key($totals, ['subtotal_native' => 1, 'fx_converted' => 1]));

            if (! $existing) {
                $quotation->number = $input['number'] ?? $this->nextNumber();
            }

            $quotation->save();
            $quotation->items()->delete();
            $quotation->sections()->delete();

            $sections = [];

            foreach ($items as $i => $item) {
                $title = trim((string) ($item['section'] ?? ''));
                $sectionId = null;

                if ($title !== '') {
                    $sections[$title] ??= $quotation->sections()->create(['position' => count($sections) + 1, 'title' => mb_substr($title, 0, 80)]);
                    $sectionId = $sections[$title]->getKey();
                }

                $quotation->items()->create([
                    'section_id' => $sectionId,
                    'position' => $i + 1,
                    'description' => $item['description'],
                    'unit' => $item['unit'] ?? null,
                    'currency' => $item['currency'],
                    'qty' => $item['qty'],
                    'unit_price' => (int) $item['unit_price'],
                    'unit_cost' => (int) ($item['unit_cost'] ?? 0),
                ]);
            }

            return $quotation;
        });
    }

    private function nextNumber(): string
    {
        $company = $this->context->current();
        $period = now()->format('Ym');

        $row = DB::table('quotation_sequences')->where('company_id', $company->getKey())->where('period', $period)->lockForUpdate()->first();

        if ($row) {
            $next = $row->last + 1;
            DB::table('quotation_sequences')->where('id', $row->id)->update(['last' => $next]);
        } else {
            $next = 1;
            DB::table('quotation_sequences')->insert(['company_id' => $company->getKey(), 'period' => $period, 'last' => 1]);
        }

        return sprintf('%s/%s/%s/%04d', $company->quote_prefix, now()->format('Y'), now()->format('m'), $next);
    }
}
