<?php

namespace Tests\Feature\Quotations;

use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Tasks\Models\Task;
use App\Support\Enums\OpportunityStage;
use App\Support\Enums\Role;

class QuotationFlowTest extends QuotationTestCase
{
    private const LOW_MARGIN = ['items' => [['description' => 'Freight', 'unit' => '', 'qty' => 1, 'unit_price' => '10.000.000', 'unit_cost' => '9.500.000']]];

    public function test_create_formats_input_and_computes_numbers_on_the_server(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);

        $payload = $this->payload($customer, ['discount' => '1.000.000', 'total' => 1, 'margin_pct' => 99]);
        $this->actingAs($sales)->post(route('quotations.store'), $payload)->assertRedirect();

        $q = $this->inCompany('BGT', fn () => Quotation::query()->with('items')->sole());
        $this->assertSame(10_000_000, $q->subtotal);
        $this->assertSame(990_000, $q->tax);
        $this->assertSame(9_990_000, $q->total);
        $this->assertSame(7_000_000, $q->cost);
        $this->assertEqualsWithDelta(22.22, $q->margin_pct, 0.01);
        $this->assertSame('draft', $q->status->value);
        $this->assertSame($sales->id, $q->owner_id);
        $this->assertCount(1, $q->items);
        $this->assertSame(10_000_000, $q->items[0]->unit_price);
        $this->assertMatchesRegularExpression('#^QT/BGT/'.now()->format('Y/m').'/0001$#', $q->number);
    }

    public function test_numbers_are_sequential_per_company_and_month(): void
    {
        $sales = $this->sales();
        $bnx = $this->sales('BNX');

        $a = $this->quotationFor($sales);
        $b = $this->quotationFor($sales);
        $c = $this->quotationFor($bnx, null, [], 'BNX');

        $this->assertStringEndsWith('/0001', $a->number);
        $this->assertStringEndsWith('/0002', $b->number);
        $this->assertStringStartsWith('QT/BNX/', $c->number);
        $this->assertStringEndsWith('/0001', $c->number);
    }

    public function test_validation_rejects_bad_input(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $this->actingAs($sales);

        $this->post(route('quotations.store'), $this->payload($customer, ['items' => []]))->assertSessionHasErrors('items');
        $this->post(route('quotations.store'), $this->payload($customer, ['valid_until' => now()->subDay()->format('Y-m-d')]))->assertSessionHasErrors('valid_until');
        $this->post(route('quotations.store'), $this->payload($customer, ['tax_rate' => 150]))->assertSessionHasErrors('tax_rate');
        $this->post(route('quotations.store'), $this->payload($customer, ['items' => [['description' => 'x', 'qty' => 0, 'unit_price' => '1000']]]))->assertSessionHasErrors('items.0.qty');
        $this->post(route('quotations.store'), $this->payload($customer, ['discount' => '99.999.999']))->assertSessionHasErrors('discount');
        $this->assertSame(0, $this->inCompany('BGT', fn () => Quotation::query()->count()));
    }

    public function test_good_margin_is_approved_automatically_then_sent_and_follow_up_is_created(): void
    {
        $sales = $this->sales();
        $q = $this->quotationFor($sales);
        $this->actingAs($sales);

        $this->post(route('quotations.submit', $q))->assertSessionHas('status', 'Quotation disetujui otomatis dan siap dikirim.');
        $this->assertSame('approved', $this->fresh($q)->status->value);

        $this->post(route('quotations.send', $q))->assertSessionHas('status');
        $this->assertSame('sent', $this->fresh($q)->status->value);

        $task = $this->inCompany('BGT', fn () => Task::query()->where('origin', 'rule:quotation_sent')->sole());
        $this->assertSame($sales->id, $task->assignee_id);
        $this->assertStringContainsString($q->number, $task->title);
    }

    public function test_low_margin_waits_for_a_manager_who_is_not_the_owner(): void
    {
        $sales = $this->sales();
        $q = $this->quotationFor($sales, null, self::LOW_MARGIN);

        $this->actingAs($sales)->post(route('quotations.submit', $q))->assertSessionHas('status', 'Margin di bawah batas, diajukan ke approval.');
        $this->assertSame('pending_approval', $this->fresh($q)->status->value);

        $this->actingAs($sales)->patch(route('quotations.approval', $q), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($sales)->post(route('quotations.send', $q))->assertSessionHasErrors('status');
        $this->actingAs($this->sales())->patch(route('quotations.approval', $q), ['decision' => 'approve'])->assertForbidden();

        $manager = $this->manager();
        $this->actingAs($manager)->patch(route('quotations.approval', $q), ['decision' => 'approve'])->assertSessionHas('status', 'Quotation disetujui.');

        $fresh = $this->fresh($q);
        $this->assertSame('approved', $fresh->status->value);
        $this->assertSame($manager->id, $fresh->approved_by);
    }

    public function test_rejection_returns_to_draft_with_a_reason_and_can_be_edited(): void
    {
        $sales = $this->sales();
        $q = $this->quotationFor($sales, null, self::LOW_MARGIN);
        $this->actingAs($sales)->post(route('quotations.submit', $q));

        $manager = $this->manager();
        $this->actingAs($manager)->patch(route('quotations.approval', $q), ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->actingAs($manager)->patch(route('quotations.approval', $q), ['decision' => 'reject', 'note' => 'Naikkan harga'])->assertSessionHas('status');

        $this->assertSame('draft', $this->fresh($q)->status->value);
        $this->actingAs($sales)->get(route('quotations.show', $q))->assertSee('Dikembalikan approver: Naikkan harga');

        $customer = $this->inCompany('BGT', fn () => $this->fresh($q)->customer);
        $this->actingAs($sales)->put(route('quotations.update', $q), $this->payload($customer))->assertRedirect(route('quotations.show', $q));
        $this->actingAs($sales)->post(route('quotations.submit', $q));
        $this->assertSame('approved', $this->fresh($q)->status->value);
    }

    public function test_supervisor_of_another_branch_cannot_approve(): void
    {
        $sales = $this->sales();
        $q = $this->quotationFor($sales, null, self::LOW_MARGIN);
        $this->actingAs($sales)->post(route('quotations.submit', $q));

        // Supervisor tidak punya izin approve; manager cabang lain tidak boleh; manager cabang yang sama boleh.
        $this->actingAs($this->supervisor())->patch(route('quotations.approval', $q), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->userWith(['BGT' => [Role::Manager, 'SBY']]))->patch(route('quotations.approval', $q), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->userWith(['BGT' => [Role::Manager, 'JKT']]))->patch(route('quotations.approval', $q), ['decision' => 'approve'])->assertSessionHas('status');
    }

    public function test_only_drafts_can_be_edited_or_deleted(): void
    {
        $sales = $this->sales();
        $q = $this->quotationFor($sales);
        $customer = $this->inCompany('BGT', fn () => $q->customer);
        $this->actingAs($sales)->post(route('quotations.submit', $q));

        $this->actingAs($sales)->put(route('quotations.update', $q), $this->payload($customer, ['title' => 'Ganti']))->assertSessionHasErrors('items');
        $this->actingAs($sales)->get(route('quotations.edit', $q))->assertRedirect(route('quotations.show', $q));
        $this->actingAs($sales)->delete(route('quotations.destroy', $q))->assertForbidden();
        $this->assertSame('FCL Jakarta - Surabaya', $this->fresh($q)->title);
    }

    public function test_draft_deletion_needs_the_delete_permission_and_branch_access(): void
    {
        $sales = $this->sales();
        $q = $this->quotationFor($sales);

        $this->actingAs($sales)->delete(route('quotations.destroy', $q))->assertForbidden();
        $this->actingAs($this->userWith(['BGT' => [Role::Manager, 'SBY']]))->delete(route('quotations.destroy', $q))->assertForbidden();
        $this->actingAs($this->manager())->delete(route('quotations.destroy', $q))->assertRedirect(route('quotations.index'));
        $this->assertSame(0, $this->inCompany('BGT', fn () => Quotation::query()->count()));
    }

    public function test_customer_decision_accept_closes_the_opportunity_as_won_at_quotation_value(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $opp = $this->inCompany('BGT', fn () => Opportunity::factory()->create(['customer_id' => $customer->id, 'owner_id' => $sales->id, 'branch_id' => $customer->branch_id]));
        $q = $this->quotationFor($sales, $customer, ['opportunity_id' => $opp->id]);
        $this->actingAs($sales);

        $this->post(route('quotations.submit', $q));
        $this->post(route('quotations.send', $q));
        $this->assertSame(OpportunityStage::QuotationSent, $this->inCompany('BGT', fn () => Opportunity::query()->find($opp->id)->stage));
        $this->assertSame(1, $this->inCompany('BGT', fn () => Task::query()->where('origin', 'rule:quotation_sent')->count()));

        $this->patch(route('quotations.decision', $q), ['decision' => 'accept'])->assertSessionHas('status', 'Quotation diterima customer.');

        $won = $this->inCompany('BGT', fn () => Opportunity::query()->find($opp->id));
        $this->assertSame(OpportunityStage::Won, $won->stage);
        $this->assertSame(11_100_000, $won->est_value_idr);
        $this->assertSame('accepted', $this->fresh($q)->status->value);
    }

    public function test_rejected_by_customer_needs_a_reason_and_keeps_the_opportunity_open(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $opp = $this->inCompany('BGT', fn () => Opportunity::factory()->create(['customer_id' => $customer->id, 'owner_id' => $sales->id, 'branch_id' => $customer->branch_id]));
        $q = $this->quotationFor($sales, $customer, ['opportunity_id' => $opp->id]);
        $this->actingAs($sales);
        $this->post(route('quotations.submit', $q));
        $this->post(route('quotations.send', $q));

        $this->patch(route('quotations.decision', $q), ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->patch(route('quotations.decision', $q), ['decision' => 'reject', 'note' => 'Harga kompetitor lebih murah'])->assertSessionHas('status');

        $this->assertSame('rejected', $this->fresh($q)->status->value);
        $this->assertFalse($this->inCompany('BGT', fn () => Opportunity::query()->find($opp->id)->stage->isClosed()));
        $this->patch(route('quotations.decision', $q), ['decision' => 'accept'])->assertSessionHasErrors('status');
    }

    public function test_opportunity_of_another_customer_is_refused(): void
    {
        $sales = $this->sales();
        $other = $this->customerFor($sales);
        $opp = $this->inCompany('BGT', fn () => Opportunity::factory()->create(['customer_id' => $other->id, 'owner_id' => $sales->id]));
        $customer = $this->customerFor($sales);

        $this->actingAs($sales)->post(route('quotations.store'), $this->payload($customer, ['opportunity_id' => $opp->id]))->assertSessionHasErrors('opportunity_id');
        $this->assertSame(0, $this->inCompany('BGT', fn () => Quotation::query()->count()));
    }

    public function test_cannot_send_past_validity_and_expire_command_marks_old_ones(): void
    {
        $sales = $this->sales();
        $q = $this->quotationFor($sales);
        $this->actingAs($sales)->post(route('quotations.submit', $q));

        $this->travel(11)->days();
        $this->actingAs($sales)->post(route('quotations.send', $q))->assertSessionHasErrors('status');

        $this->artisan('quotations:expire')->assertSuccessful();
        $this->assertSame('expired', $this->fresh($q)->status->value);
    }

    public function test_submit_refuses_empty_total(): void
    {
        $sales = $this->sales();
        $q = $this->quotationFor($sales, null, ['items' => [['description' => 'Gratis', 'qty' => 1, 'unit_price' => 0]]]);

        $this->actingAs($sales)->post(route('quotations.submit', $q))->assertSessionHasErrors('status');
        $this->assertSame('draft', $this->fresh($q)->status->value);
    }
}
