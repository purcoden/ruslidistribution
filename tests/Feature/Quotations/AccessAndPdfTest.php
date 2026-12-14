<?php

namespace Tests\Feature\Quotations;

use App\Modules\Quotations\Support\QuotationPdf;
use App\Support\Enums\Role;

class AccessAndPdfTest extends QuotationTestCase
{
    public function test_list_scope_follows_role_and_company(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $this->quotationFor($a, $this->customerFor($a, 'BGT', ['name' => 'PT Milik A']));
        $this->quotationFor($b, $this->customerFor($b, 'BGT', ['name' => 'PT Milik B']));
        $o = $this->sales('BNX');
        $this->quotationFor($o, $this->customerFor($o, 'BNX', ['name' => 'PT Perusahaan Lain']), [], 'BNX');

        $this->actingAs($a)->get(route('quotations.index'))->assertSee('PT Milik A')->assertDontSee('PT Milik B')->assertDontSee('PT Perusahaan Lain');
        $this->actingAs($this->supervisor())->get(route('quotations.index'))->assertSee('PT Milik A')->assertSee('PT Milik B')->assertDontSee('PT Perusahaan Lain');
    }

    public function test_sales_cannot_open_or_change_a_colleagues_quotation(): void
    {
        $a = $this->sales();
        $q = $this->quotationFor($a);
        $b = $this->sales();

        $this->actingAs($b)->get(route('quotations.show', $q))->assertForbidden();
        $this->actingAs($b)->get(route('quotations.edit', $q))->assertForbidden();
        $this->actingAs($b)->post(route('quotations.submit', $q))->assertForbidden();
        $this->actingAs($b)->get(route('quotations.pdf', $q))->assertForbidden();
    }

    public function test_quotation_of_another_company_is_not_reachable(): void
    {
        $other = $this->sales('BNX');
        $q = $this->quotationFor($other, null, [], 'BNX');
        $both = $this->userWith(['BGT' => [Role::Manager, null], 'BNX' => [Role::Manager, null]]);

        $this->actingAs($both)->get(route('quotations.show', $q))->assertNotFound();
        $this->actingAs($both)->withSession(['company_id' => $this->company('BNX')->id])->get(route('quotations.show', $q))->assertOk();
    }

    public function test_direksi_can_view_but_not_create_or_edit(): void
    {
        $sales = $this->sales();
        $q = $this->quotationFor($sales);
        $direksi = $this->userWith(['BGT' => Role::Direksi]);

        $this->actingAs($direksi)->get(route('quotations.show', $q))->assertOk();
        $this->actingAs($direksi)->get(route('quotations.create'))->assertForbidden();
        $this->actingAs($direksi)->post(route('quotations.submit', $q))->assertForbidden();
    }

    public function test_pdf_is_blocked_for_unapproved_quotations(): void
    {
        $sales = $this->sales();
        $q = $this->quotationFor($sales);

        $this->actingAs($sales)->get(route('quotations.pdf', $q))->assertForbidden();
    }

    public function test_pdf_renders_with_company_letterhead_and_hides_internal_cost(): void
    {
        $sales = $this->sales();
        $q = $this->quotationFor($sales);
        $this->actingAs($sales)->post(route('quotations.submit', $q));

        $response = $this->actingAs($sales)->get(route('quotations.pdf', $q))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $pdf = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(2000, strlen($pdf));

        // Isi tampilan (HTML) yang menjadi sumber PDF tidak boleh memuat biaya/margin.
        $html = view('quotations.pdf', [
            'quotation' => $this->inCompany('BGT', fn () => $this->fresh($q)->load(['customer.primaryContact', 'owner:id,name', 'items'])),
            'company' => $this->company('BGT'),
            'logo' => null,
            'branch' => null,
            'palette' => QuotationPdf::PALETTES['BGT'],
        ])->render();
        $this->assertStringContainsString('Penawaran Harga', $html);
        $this->assertStringContainsString($q->number, $html);
        $this->assertStringNotContainsString('7.000.000', $html);
        $this->assertStringNotContainsString('Biaya internal', $html);
        $this->assertStringNotContainsString('Margin', $html);
    }

    public function test_new_form_prefills_defaults(): void
    {
        $sales = $this->sales();

        $this->actingAs($sales)->get(route('quotations.create'))->assertOk()->assertSee('Quotation baru')->assertSee('Syarat');
    }

    public function test_guests_are_redirected(): void
    {
        $this->get(route('quotations.index'))->assertRedirect(route('login'));
        $this->get(route('rate-inquiries.index'))->assertRedirect(route('login'));
    }

    public function test_each_company_pdf_uses_its_own_palette(): void
    {
        $render = fn (string $code) => view('quotations.pdf', [
            'quotation' => $this->inCompany('BGT', fn () => $this->quotationFor($this->sales())->load(['customer.primaryContact', 'owner:id,name', 'items'])),
            'company' => $this->company($code), 'logo' => null, 'branch' => null,
            'palette' => QuotationPdf::PALETTES[$code],
        ])->render();

        $this->assertStringContainsString('#087A30', $render('BGT'));
        $this->assertStringContainsString('#D10A1A', $render('BNX'));
        $this->assertStringContainsString('#E01F26', $render('TTL'));
        $this->assertSame(['BGT', 'BNX', 'TTL'], array_keys(QuotationPdf::PALETTES));
    }
}
