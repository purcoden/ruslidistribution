<?php

namespace Tests\Feature\Quotations;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Quotations\Mail\QuotationMail;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationTemplate;
use App\Modules\Quotations\Models\RateInquiry;
use App\Modules\Quotations\Support\QuotationPdf;
use App\Modules\Tasks\Models\Interaction;
use App\Modules\Tasks\Models\Task;
use App\Support\Enums\OpportunityStage;
use App\Support\Enums\Role;
use Illuminate\Support\Facades\Mail;

class QuotationExtrasTest extends QuotationTestCase
{
    /** @return array<string, mixed> */
    private function usd(Customer $customer, array $override = []): array
    {
        return $this->payload($customer, $override + [
            'currency' => 'USD', 'exchange_rate' => '15.500,50', 'tax_rate' => 0,
            'items' => [['description' => 'Ocean freight', 'qty' => 2, 'unit_price' => '1.250,50', 'unit_cost' => '1,000']],
        ]);
    }

    private function approved(User $sales, ?Customer $customer = null, array $override = []): Quotation
    {
        $q = $this->quotationFor($sales, $customer, $override);
        $this->actingAs($sales)->post(route('quotations.submit', $q));

        return $this->fresh($q);
    }

    // ---- Mata uang ----

    public function test_foreign_currency_is_stored_in_minor_units_with_exchange_rate(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);

        $this->actingAs($sales)->post(route('quotations.store'), $this->usd($customer))->assertRedirect();

        $q = $this->inCompany('BGT', fn () => Quotation::query()->with('items')->sole());
        $this->assertSame('USD', $q->currency->value);
        $this->assertSame(15500.5, $q->exchange_rate);
        $this->assertSame(125050, $q->items[0]->unit_price);
        $this->assertSame(100000, $q->items[0]->unit_cost);
        $this->assertSame(250100, $q->subtotal);
        $this->assertSame(250100, $q->total);
        $this->assertSame(20.0, round($q->margin_pct, 0));
        $this->assertSame((int) round(2501.00 * 15500.5), $q->totalInIdr());
    }

    public function test_exchange_rate_is_required_for_foreign_currency_and_forced_to_one_for_idr(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $this->actingAs($sales);

        $this->post(route('quotations.store'), $this->usd($customer, ['exchange_rate' => '']))->assertSessionHasErrors('exchange_rate');
        $this->post(route('quotations.store'), $this->payload($customer, ['currency' => 'XYZ']))->assertSessionHasErrors('currency');

        $this->post(route('quotations.store'), $this->payload($customer, ['exchange_rate' => '999']))->assertRedirect();
        $this->assertSame(1.0, $this->inCompany('BGT', fn () => Quotation::query()->sole()->exchange_rate));
    }

    public function test_accepting_a_foreign_quotation_records_the_deal_value_in_rupiah(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $opp = $this->inCompany('BGT', fn () => Opportunity::factory()->create(['customer_id' => $customer->id, 'owner_id' => $sales->id, 'branch_id' => $customer->branch_id]));
        $this->actingAs($sales)->post(route('quotations.store'), $this->usd($customer, ['opportunity_id' => $opp->id, 'exchange_rate' => '16000']));
        $q = $this->inCompany('BGT', fn () => Quotation::query()->sole());

        $this->post(route('quotations.submit', $q));
        $this->post(route('quotations.send', $q));
        $this->patch(route('quotations.decision', $q), ['decision' => 'accept']);

        $won = $this->inCompany('BGT', fn () => Opportunity::query()->find($opp->id));
        $this->assertSame(OpportunityStage::Won, $won->stage);
        $this->assertSame(2501 * 16000, $won->est_value_idr);
    }

    public function test_foreign_pdf_and_show_display_the_currency(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $this->actingAs($sales)->post(route('quotations.store'), $this->usd($customer));
        $q = $this->inCompany('BGT', fn () => Quotation::query()->sole());

        $this->get(route('quotations.show', $q))->assertSee('USD 2.501,00');
        $html = view('quotations.pdf', ['quotation' => $this->inCompany('BGT', fn () => $q->load(['customer.primaryContact', 'owner:id,name', 'items'])), 'company' => $this->company('BGT'), 'logo' => null, 'branch' => null, 'palette' => QuotationPdf::PALETTES['BGT']])->render();
        $this->assertStringContainsString('USD 1.250,50', $html);
    }

    public function test_rate_inquiry_answer_in_usd_prefills_a_usd_quotation(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $this->actingAs($sales)->post(route('rate-inquiries.store'), ['customer_id' => $customer->id, 'service_type' => 'ocean_fcl', 'origin' => 'Priok', 'destination' => 'Singapore', 'cargo' => 'Garment']);
        $inquiry = $this->inCompany('BGT', fn () => RateInquiry::query()->sole());

        $this->actingAs($this->supervisor())->patch(route('rate-inquiries.answer', $inquiry), ['currency' => 'USD', 'answer_cost' => '850,50'])->assertSessionHas('status');
        $fresh = $this->inCompany('BGT', fn () => RateInquiry::query()->sole());
        $this->assertSame(85050, $fresh->answer_cost);
        $this->assertSame('USD', $fresh->currency->value);

        $this->actingAs($sales)->get(route('quotations.create', ['rate_inquiry_id' => $inquiry->id]))->assertOk()
            ->assertViewHas('quotation', fn ($q) => $q->currency->value === 'USD')
            ->assertViewHas('items', fn ($items) => $items[0]['unit_cost'] === '850.5');
    }

    // ---- Template ----

    public function test_save_and_reuse_a_template_without_internal_cost(): void
    {
        $sales = $this->sales();
        $q = $this->quotationFor($sales);

        $this->actingAs($sales)->post(route('quotations.template.store', $q), ['name' => 'FCL Jakarta-Surabaya'])->assertSessionHas('status', 'Template disimpan.');

        $t = $this->inCompany('BGT', fn () => QuotationTemplate::query()->sole());
        $this->assertSame('FCL Jakarta-Surabaya', $t->name);
        $this->assertSame(10_000_000, $t->items[0]['unit_price']);
        $this->assertArrayNotHasKey('unit_cost', $t->items[0]);

        $this->actingAs($sales)->post(route('quotations.template.store', $q), ['name' => 'FCL Jakarta-Surabaya'])->assertSessionHasErrors('name');

        $other = $this->sales();
        $this->actingAs($other)->get(route('quotations.create', ['template' => $t->id]))->assertOk()
            ->assertSee('Ocean freight 40HC')->assertSee('10000000', false)->assertSee('Pembayaran 14 hari.');
    }

    public function test_templates_are_company_scoped_and_deletion_is_limited(): void
    {
        $sales = $this->sales();
        $q = $this->quotationFor($sales);
        $this->actingAs($sales)->post(route('quotations.template.store', $q), ['name' => 'Punya A']);
        $t = $this->inCompany('BGT', fn () => QuotationTemplate::query()->sole());

        $bnx = $this->sales('BNX');
        $this->actingAs($bnx)->get(route('quotations.create'))->assertDontSee('Punya A');
        $this->actingAs($bnx)->delete(route('quotations.template.destroy', $t))->assertNotFound();

        $this->actingAs($this->sales())->delete(route('quotations.template.destroy', $t))->assertForbidden();
        $this->actingAs($this->manager())->delete(route('quotations.template.destroy', $t))->assertSessionHas('status', 'Template dihapus.');
        $this->assertSame(0, $this->inCompany('BGT', fn () => QuotationTemplate::query()->count()));
    }

    // ---- Revisi ----

    public function test_revision_gets_a_numbered_draft_copy_and_supersedes_the_old_one_when_sent(): void
    {
        $sales = $this->sales();
        $orig = $this->approved($sales);
        $this->actingAs($sales)->post(route('quotations.send', $orig));

        $this->post(route('quotations.revise', $orig))->assertRedirect();
        $r1 = $this->inCompany('BGT', fn () => Quotation::query()->where('revision_no', 1)->sole());
        $this->assertSame($orig->number.'-R1', $r1->number);
        $this->assertSame('draft', $r1->status->value);
        $this->assertSame($orig->id, $r1->parent_id);
        $this->assertSame($orig->total, $r1->total);
        $this->assertCount(1, $this->inCompany('BGT', fn () => $r1->items));
        $this->assertSame('sent', $this->fresh($orig)->status->value);

        $this->post(route('quotations.submit', $r1));
        $this->post(route('quotations.send', $r1));
        $this->assertSame('superseded', $this->fresh($orig)->status->value);
        $this->assertSame('sent', $this->fresh($r1)->status->value);

        // Revisi dari revisi tetap memakai nomor induk dan naik urutannya.
        $this->post(route('quotations.revise', $r1));
        $this->assertSame($orig->number.'-R2', $this->inCompany('BGT', fn () => Quotation::query()->where('revision_no', 2)->sole()->number));
    }

    public function test_only_issued_quotations_can_be_revised_and_not_accepted_ones(): void
    {
        $sales = $this->sales();
        $draft = $this->quotationFor($sales);
        $this->actingAs($sales)->post(route('quotations.revise', $draft))->assertSessionHasErrors('status');

        $q = $this->approved($sales);
        $this->post(route('quotations.send', $q));
        $this->patch(route('quotations.decision', $q), ['decision' => 'accept']);
        $this->post(route('quotations.revise', $q))->assertSessionHasErrors('status');
        $this->assertSame(0, $this->inCompany('BGT', fn () => Quotation::query()->where('revision_no', '>', 0)->count()));
        $this->actingAs($this->sales())->post(route('quotations.revise', $q))->assertForbidden();
    }

    public function test_superseded_quotation_still_downloads_and_shows_versions(): void
    {
        $sales = $this->sales();
        $orig = $this->approved($sales);
        $this->actingAs($sales)->post(route('quotations.send', $orig));
        $this->post(route('quotations.revise', $orig));
        $r1 = $this->inCompany('BGT', fn () => Quotation::query()->where('revision_no', 1)->sole());
        $this->post(route('quotations.submit', $r1));
        $this->post(route('quotations.send', $r1));

        $this->get(route('quotations.pdf', $orig))->assertOk();
        $this->get(route('quotations.show', $r1))->assertSee($orig->number)->assertSee('Digantikan revisi');
    }

    // ---- Email ----

    public function test_email_with_pdf_is_queued_marks_sent_and_logs_an_interaction(): void
    {
        Mail::fake();
        $sales = $this->sales();
        $q = $this->approved($sales);

        $this->actingAs($sales)->post(route('quotations.email', $q), [
            'to' => 'rudi@samudra.test, purchasing@samudra.test', 'cc' => 'boss@samudra.test', 'subject' => 'Penawaran FCL', 'message' => "Yth. Pak Rudi,\n\nTerlampir penawaran.",
        ])->assertSessionHas('status', 'Email dikirim ke rudi@samudra.test, purchasing@samudra.test.');

        Mail::assertQueued(QuotationMail::class, fn (QuotationMail $m) => $m->hasTo('rudi@samudra.test') && $m->hasTo('purchasing@samudra.test')
            && $m->hasCc('boss@samudra.test') && $m->subjectLine === 'Penawaran FCL' && $m->replyToEmail === $sales->email);

        $this->assertSame('sent', $this->fresh($q)->status->value);
        $this->assertSame(1, $this->inCompany('BGT', fn () => Task::query()->where('origin', 'rule:quotation_sent')->count()));
        $this->assertSame('email', $this->inCompany('BGT', fn () => Interaction::query()->sole()->kind->value));
    }

    public function test_the_queued_mail_renders_with_company_branding_and_a_pdf_attachment(): void
    {
        $sales = $this->sales();
        $q = $this->approved($sales);

        $mail = new QuotationMail($this->company('BGT')->id, $q->id, 'Penawaran', "Halo\n\nIni penawaran.", $sales->email, $sales->name);

        $rendered = $mail->render();
        $this->assertStringContainsString('PT Bina Global Transport', $rendered);
        $this->assertStringContainsString('Ini penawaran.', $rendered);
        $attachments = $mail->attachments();
        $this->assertCount(1, $attachments);
        $this->assertSame('application/pdf', $attachments[0]->mime);
        $this->assertSame('qt-bgt-'.now()->format('Y').'-'.now()->format('m').'-0001.pdf', $attachments[0]->as);
        $this->assertSame('BGT', $this->inCompany('BGT', fn () => 'BGT'));
    }

    public function test_resending_a_sent_quotation_does_not_duplicate_follow_up(): void
    {
        Mail::fake();
        $sales = $this->sales();
        $q = $this->approved($sales);
        $data = ['to' => 'a@b.test', 'subject' => 'S', 'message' => 'Pesan'];

        $this->actingAs($sales)->post(route('quotations.email', $q), $data);
        $this->post(route('quotations.email', $q), $data)->assertSessionHas('status');

        Mail::assertQueuedCount(2);
        $this->assertSame(1, $this->inCompany('BGT', fn () => Task::query()->where('origin', 'rule:quotation_sent')->count()));
    }

    public function test_email_is_refused_for_drafts_pending_and_invalid_input(): void
    {
        Mail::fake();
        $sales = $this->sales();
        $draft = $this->quotationFor($sales);
        $ok = ['to' => 'a@b.test', 'subject' => 'S', 'message' => 'Pesan'];

        $this->actingAs($sales)->post(route('quotations.email', $draft), $ok)->assertSessionHasErrors('status');

        $q = $this->approved($sales);
        $this->post(route('quotations.email', $q), ['to' => 'bukan-email'] + $ok)->assertSessionHasErrors('to.0');
        $this->post(route('quotations.email', $q), ['to' => ''] + $ok)->assertSessionHasErrors('to');
        $this->post(route('quotations.email', $q), ['message' => ''] + $ok)->assertSessionHasErrors('message');
        $this->post(route('quotations.email', $q), ['to' => 'a@b.test, c@d.test, e@f.test, g@h.test, i@j.test, k@l.test'] + $ok)->assertSessionHasErrors('to');

        Mail::assertNothingQueued();
        $this->assertSame('approved', $this->fresh($q)->status->value);
    }

    public function test_only_the_owner_side_can_email(): void
    {
        Mail::fake();
        $sales = $this->sales();
        $q = $this->approved($sales);

        $this->actingAs($this->sales())->post(route('quotations.email', $q), ['to' => 'a@b.test', 'subject' => 'S', 'message' => 'P'])->assertForbidden();
        $this->actingAs($this->userWith(['BGT' => Role::Direksi]))->post(route('quotations.email', $q), ['to' => 'a@b.test', 'subject' => 'S', 'message' => 'P'])->assertForbidden();
        Mail::assertNothingQueued();
    }

    public function test_email_form_suggests_the_primary_contact_email(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $this->inCompany('BGT', fn () => Contact::query()->create(['customer_id' => $customer->id, 'name' => 'Pak Rudi', 'email' => 'rudi@samudra.test', 'is_primary' => true]));
        $q = $this->approved($sales, $customer);

        $this->actingAs($sales)->get(route('quotations.show', $q))->assertSee('rudi@samudra.test')->assertSee('Kirim lewat email')->assertSee('Yth. Pak Rudi');
    }
}
