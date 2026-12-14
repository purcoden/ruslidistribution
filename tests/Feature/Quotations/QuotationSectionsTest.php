<?php

namespace Tests\Feature\Quotations;

use App\Modules\Customers\Models\Customer;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationTemplate;
use App\Modules\Quotations\Support\QuotationPdf;
use App\Modules\Settings\Models\MasterCurrency;
use App\Modules\Settings\Models\MasterUnit;

class QuotationSectionsTest extends QuotationTestCase
{
    /** @return array<string, mixed> */
    private function sectioned(Customer $customer, array $override = []): array
    {
        return $override + [
            'customer_id' => $customer->id, 'title' => 'Penawaran Ekspor FCL', 'valid_until' => now()->addDays(10)->format('Y-m-d'), 'tax_rate' => 0,
            'incoterm' => 'fob', 'incoterm_place' => 'Jakarta',
            'items' => [
                ['section' => 'Ocean Freight', 'description' => 'FCL 40ft HC Priok - Shanghai', 'unit' => 'per kontainer', 'qty' => 4, 'unit_price' => '9.500.000', 'unit_cost' => '7.000.000'],
                ['section' => 'Ocean Freight', 'description' => 'THC Origin', 'unit' => 'per kontainer', 'qty' => 4, 'unit_price' => '2.150.000', 'unit_cost' => '1.000.000'],
                ['section' => 'Customs Clearance', 'description' => 'Jasa PPJK ekspor', 'unit' => 'per dokumen', 'qty' => 1, 'unit_price' => '1.500.000', 'unit_cost' => '500.000'],
                ['section' => 'Trucking', 'description' => 'Trucking Cikarang - Priok', 'unit' => 'per trip', 'qty' => 4, 'unit_price' => '3.200.000', 'unit_cost' => '1.000.000'],
            ],
        ];
    }

    public function test_sections_and_incoterms_are_saved_with_server_totals(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);

        $this->actingAs($sales)->post(route('quotations.store'), $this->sectioned($customer))->assertRedirect();

        $q = $this->inCompany('BGT', fn () => Quotation::query()->with(['items.section', 'sections'])->sole());
        $this->assertSame(['Ocean Freight', 'Customs Clearance', 'Trucking'], $q->sections->pluck('title')->all());
        $this->assertSame('FOB', $q->incoterm);
        $this->assertNull($q->fx_currency);
        $this->assertSame(38_000_000 + 8_600_000 + 1_500_000 + 12_800_000, $q->subtotal);
        $this->assertNull($q->items[0]->currency);
        $this->assertSame('Ocean Freight', $q->items[1]->section->title);
    }

    public function test_form_never_sends_per_line_currency_even_if_a_client_tries(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $payload = $this->sectioned($customer, ['fx_currency' => 'USD', 'fx_rate' => '16000']);
        $payload['items'][0]['currency'] = 'USD';

        $this->actingAs($sales)->post(route('quotations.store'), $payload)->assertRedirect();

        $q = $this->inCompany('BGT', fn () => Quotation::query()->with('items')->sole());
        $this->assertNull($q->fx_currency);
        $this->assertNull($q->items[0]->currency);
        $this->assertSame(38_000_000, $q->items[0]->lineTotal());
    }

    public function test_foreign_document_takes_the_latest_rate_from_configuration_when_blank(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        MasterCurrency::query()->where('code', 'USD')->update(['rate_idr' => 16250]);
        $payload = $this->sectioned($customer, ['currency' => 'USD', 'exchange_rate' => '']);
        $payload['items'] = [['section' => 'Freight', 'description' => 'Ocean', 'qty' => 1, 'unit_price' => '1.000', 'unit_cost' => '700']];

        $this->actingAs($sales)->post(route('quotations.store'), $payload)->assertRedirect();

        $q = $this->inCompany('BGT', fn () => Quotation::query()->sole());
        $this->assertSame(16250.0, $q->exchange_rate);
        $this->assertSame(100000, $q->subtotal);
        $this->assertSame('USD', $q->currency->value);
    }

    public function test_edit_form_and_show_page_render_sections_and_totals(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $this->actingAs($sales)->post(route('quotations.store'), $this->sectioned($customer));
        $q = $this->inCompany('BGT', fn () => Quotation::query()->sole());

        $this->get(route('quotations.edit', $q))->assertOk()->assertSee('Ringkasan')->assertSee('Alur persetujuan')->assertSee('Tampilan PDF')->assertSee('Tambah layanan')->assertSee('Ocean Freight')->assertSee('Customs Clearance')
            ->assertSee('Currency')->assertDontSee('Mata uang asing')->assertDontSee('Mata uang tambahan')->assertDontSee('Mata uang dokumen')->assertDontSee('Tambah bagian');
        $this->get(route('quotations.show', $q))->assertOk()->assertSee('Ocean Freight')->assertSee('Trucking')->assertSee('Incoterms')->assertSee('FOB Jakarta');
    }

    public function test_units_in_the_form_come_from_the_unit_configuration(): void
    {
        $sales = $this->sales();
        MasterUnit::query()->create(['name' => 'per drum custom', 'active' => true, 'sort' => 99]);
        MasterUnit::query()->create(['name' => 'per satuan nonaktif', 'active' => false, 'sort' => 100]);

        $this->actingAs($sales)->get(route('quotations.create'))->assertOk()->assertSee('per drum custom')->assertSee('per kontainer 40HC')->assertDontSee('per satuan nonaktif');
    }

    public function test_pdf_follows_the_display_options(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $render = fn (array $opts) => function () use ($sales, $customer, $opts) {
            $this->actingAs($sales)->post(route('quotations.store'), $this->sectioned($customer) + ['pdf_options' => ['_present' => '1'] + $opts]);
            $q = $this->inCompany('BGT', fn () => Quotation::query()->latest('id')->first()->load(['customer.primaryContact', 'owner:id,name', 'items.section', 'sections']));

            return view('quotations.pdf', ['quotation' => $q, 'company' => $this->company('BGT'), 'logo' => null, 'branch' => null, 'palette' => QuotationPdf::PALETTES['BGT']])->render();
        };

        $all = $render(['section_subtotals' => '1', 'combined_total' => '1', 'signature' => '1'])();
        $this->assertStringContainsString('Ocean Freight', $all);
        $this->assertStringContainsString('Incoterms', $all);
        $this->assertStringContainsString('Harga satuan', $all);
        $this->assertStringContainsString('Hormat kami', $all);
        $this->assertStringContainsString('Rp 46.600.000', $all);               // subtotal layanan Ocean Freight (38.000.000 + 8.600.000)

        $minimal = $render(['hide_unit_prices' => '1'])();
        $this->assertStringNotContainsString('Harga satuan', $minimal);
        $this->assertStringNotContainsString('Hormat kami', $minimal);
        $this->assertStringNotContainsString('Rp 46.600.000', $minimal);
        $this->assertStringNotContainsString('7.000.000', $minimal);             // biaya internal tidak pernah tercetak
    }

    public function test_default_pdf_options_apply_when_the_form_sends_none(): void
    {
        $this->assertTrue((new Quotation)->pdfOption('section_subtotals'));
        $this->assertTrue((new Quotation)->pdfOption('combined_total'));
        $this->assertTrue((new Quotation)->pdfOption('signature'));
        $this->assertFalse((new Quotation)->pdfOption('hide_unit_prices'));
    }

    public function test_revision_and_template_keep_sections_and_incoterms(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $this->actingAs($sales)->post(route('quotations.store'), $this->sectioned($customer));
        $q = $this->inCompany('BGT', fn () => Quotation::query()->sole());
        $this->post(route('quotations.submit', $q));
        $this->post(route('quotations.send', $q));

        $this->post(route('quotations.revise', $q))->assertRedirect();
        $r = $this->inCompany('BGT', fn () => Quotation::query()->where('revision_no', 1)->with(['items.section', 'sections'])->sole());
        $this->assertSame(['Ocean Freight', 'Customs Clearance', 'Trucking'], $r->sections->pluck('title')->all());
        $this->assertSame('FOB', $r->incoterm);
        $this->assertSame($q->fresh()->total, $r->total);

        $this->post(route('quotations.template.store', $q), ['name' => 'Ekspor FCL standar']);
        $t = $this->inCompany('BGT', fn () => QuotationTemplate::query()->sole());
        $this->assertSame('Ocean Freight', $t->items[0]['section']);
        $this->get(route('quotations.create', ['template' => $t->id]))->assertOk()
            ->assertViewHas('items', fn ($items) => $items[0]['section'] === 'Ocean Freight' && $items[0]['unit_price'] === '9500000');
    }

    public function test_legacy_flat_payloads_without_sections_still_work(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);

        $this->actingAs($sales)->post(route('quotations.store'), $this->payload($customer))->assertRedirect();

        $q = $this->inCompany('BGT', fn () => Quotation::query()->with('sections')->sole());
        $this->assertCount(0, $q->sections);
        $this->assertSame(11_100_000, $q->total);
        $this->get(route('quotations.show', $q))->assertOk()->assertSee('Ocean freight 40HC');
    }
}
