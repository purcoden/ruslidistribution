<?php

namespace Tests\Feature\Visits;

use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Visits\Models\Visit;
use App\Support\Enums\OpportunityStage;
use App\Support\Enums\Role;

class ScheduleAndApprovalTest extends VisitTestCase
{
    /** @return array<string, mixed> */
    private function form(int $customerId, array $override = []): array
    {
        return $override + ['customer_id' => $customerId, 'date' => now()->format('Y-m-d'), 'time' => '10:00', 'purpose' => 'Presentasi layanan'];
    }

    public function test_sales_schedule_needs_approval_and_can_only_be_for_themselves(): void
    {
        $sales = $this->sales();
        $colleague = $this->sales();
        $customer = $this->customerFor($sales);

        $this->actingAs($sales)->post(route('visits.store'), $this->form($customer->id, ['user_id' => $colleague->id]))->assertRedirect();

        $visit = $this->inCompany('BGT', fn () => Visit::query()->sole());
        $this->assertSame($sales->id, $visit->user_id);
        $this->assertSame('pending', $visit->approval->value);
        $this->assertNull($visit->approved_by);
        $this->assertSame($customer->branch_id, $visit->branch_id);
    }

    public function test_supervisor_schedule_for_a_sales_is_approved_immediately(): void
    {
        $sales = $this->sales();
        $supervisor = $this->supervisor();
        $customer = $this->customerFor($sales);

        $this->actingAs($supervisor)->post(route('visits.store'), $this->form($customer->id, ['user_id' => $sales->id]))->assertRedirect();

        $visit = $this->inCompany('BGT', fn () => Visit::query()->sole());
        $this->assertSame($sales->id, $visit->user_id);
        $this->assertSame('approved', $visit->approval->value);
        $this->assertSame($supervisor->id, $visit->approved_by);
    }

    public function test_sales_cannot_schedule_for_customers_they_do_not_own_or_other_companies(): void
    {
        $sales = $this->sales();
        $foreign = $this->customerFor($this->sales());
        $otherCompany = $this->customerFor($this->sales('BNX'), 'BNX');

        $this->actingAs($sales)->post(route('visits.store'), $this->form($foreign->id))->assertForbidden();
        $this->actingAs($sales)->post(route('visits.store'), $this->form($otherCompany->id))->assertSessionHasErrors('customer_id');
        $this->assertSame(0, Visit::query()->withoutGlobalScopes()->count());
    }

    public function test_validation_blocks_past_dates_and_missing_fields(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);

        $this->actingAs($sales)->post(route('visits.store'), $this->form($customer->id, ['date' => now()->subDay()->format('Y-m-d')]))->assertSessionHasErrors('date');
        $this->actingAs($sales)->post(route('visits.store'), ['customer_id' => $customer->id])->assertSessionHasErrors(['date', 'time', 'purpose']);
    }

    public function test_scheduling_with_an_opportunity_moves_the_lead_to_field_visit_scheduled(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $opportunity = $this->inCompany('BGT', fn () => Opportunity::factory()->create(['customer_id' => $customer->id, 'owner_id' => $sales->id, 'branch_id' => $customer->branch_id]));

        $this->actingAs($sales)->post(route('visits.store'), $this->form($customer->id, ['opportunity_id' => $opportunity->id, 'date' => now()->addDay()->format('Y-m-d')]))->assertRedirect();

        $fresh = $this->inCompany('BGT', fn () => Opportunity::query()->findOrFail($opportunity->id));
        $this->assertSame(OpportunityStage::VisitScheduled, $fresh->stage);
        $this->assertSame(now()->addDay()->format('Y-m-d'), $fresh->next_visit_at->format('Y-m-d'));
    }

    public function test_opportunity_of_another_customer_is_refused(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $other = $this->customerFor($sales);
        $opportunity = $this->inCompany('BGT', fn () => Opportunity::factory()->create(['customer_id' => $other->id, 'owner_id' => $sales->id]));

        $this->actingAs($sales)->post(route('visits.store'), $this->form($customer->id, ['opportunity_id' => $opportunity->id]))->assertSessionHasErrors('opportunity_id');
        $this->assertSame(0, $this->inCompany('BGT', fn () => Visit::query()->count()));
    }

    public function test_supervisor_approves_and_the_sales_can_then_check_in(): void
    {
        $sales = $this->sales();
        $supervisor = $this->supervisor();
        $visit = $this->visitFor($sales, null, ['approval' => 'pending']);

        $this->actingAs($supervisor)->patch(route('visits.approval', $visit), ['decision' => 'approve'])->assertSessionHas('status', 'Jadwal disetujui.');
        $this->assertSame('approved', $this->fresh($visit)->approval->value);

        $this->checkIn($sales, $visit)->assertOk();
    }

    public function test_rejecting_requires_a_reason_and_cancels_the_visit(): void
    {
        $sales = $this->sales();
        $supervisor = $this->supervisor();
        $visit = $this->visitFor($sales, null, ['approval' => 'pending']);

        $this->actingAs($supervisor)->patch(route('visits.approval', $visit), ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->actingAs($supervisor)->patch(route('visits.approval', $visit), ['decision' => 'reject', 'note' => 'Customer sedang audit'])->assertSessionHas('status');

        $fresh = $this->fresh($visit);
        $this->assertSame('rejected', $fresh->approval->value);
        $this->assertSame('cancelled', $fresh->status->value);
        $this->checkIn($sales, $visit)->assertStatus(422);
    }

    public function test_sales_cannot_approve_their_own_schedule_and_decisions_are_final(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales, null, ['approval' => 'pending']);

        $this->actingAs($sales)->patch(route('visits.approval', $visit), ['decision' => 'approve'])->assertForbidden();

        $this->actingAs($this->supervisor())->patch(route('visits.approval', $visit), ['decision' => 'approve']);
        $this->actingAs($this->supervisor())->patch(route('visits.approval', $visit), ['decision' => 'reject', 'note' => 'x'])->assertSessionHasErrors('decision');
        $this->assertSame('approved', $this->fresh($visit)->approval->value);
    }

    public function test_supervisor_of_another_branch_cannot_approve(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales, null, ['approval' => 'pending']);

        $this->actingAs($this->supervisor('BGT', 'SBY'))->patch(route('visits.approval', $visit), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->userWith(['BGT' => Role::Direksi]))->patch(route('visits.approval', $visit), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->userWith(['BGT' => Role::Manager]))->patch(route('visits.approval', $visit), ['decision' => 'approve'])->assertRedirect();
    }

    public function test_list_scope_follows_role_and_company(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $this->visitFor($a, $this->customerFor($a, 'BGT', ['name' => 'PT Milik A']));
        $this->visitFor($b, $this->customerFor($b, 'BGT', ['name' => 'PT Milik B']));
        $this->visitFor($this->sales('BNX'), $this->customerFor($this->sales('BNX'), 'BNX', ['name' => 'PT Perusahaan Lain']), [], 'BNX');

        $this->actingAs($a)->get(route('visits.index'))->assertOk()->assertSee('PT Milik A')->assertDontSee('PT Milik B')->assertDontSee('PT Perusahaan Lain');
        $this->actingAs($this->supervisor())->get(route('visits.index'))->assertSee('PT Milik A')->assertSee('PT Milik B')->assertDontSee('PT Perusahaan Lain');
        $this->actingAs($a)->get(route('visits.show', $this->inCompany('BGT', fn () => Visit::query()->whereHas('customer', fn ($q) => $q->where('name', 'PT Milik B'))->firstOrFail())))->assertForbidden();
    }

    public function test_tabs_show_pending_approvals_only_to_approvers(): void
    {
        $sales = $this->sales();
        $this->visitFor($sales, null, ['approval' => 'pending', 'scheduled_at' => now()->addDays(3)]);

        $this->actingAs($sales)->get(route('visits.index'))->assertDontSee('Perlu persetujuan');
        $this->actingAs($sales)->get(route('visits.index', ['tab' => 'approval']))->assertNotFound();
        $this->actingAs($this->supervisor())->get(route('visits.index', ['tab' => 'approval']))->assertOk()->assertSee('Perlu persetujuan · 1');
    }

    public function test_direksi_can_view_but_not_create_or_perform(): void
    {
        $direksi = $this->userWith(['BGT' => Role::Direksi]);
        $sales = $this->sales();
        $visit = $this->visitFor($sales);

        $this->actingAs($direksi)->get(route('visits.show', $visit))->assertOk();
        $this->actingAs($direksi)->get(route('visits.create'))->assertForbidden();
        $this->actingAs($direksi)->get(route('visits.check-in', $visit))->assertForbidden();
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('visits.index'))->assertRedirect(route('login'));
        $this->postJson(route('visits.check-in.store', 1))->assertUnauthorized();
    }
}
