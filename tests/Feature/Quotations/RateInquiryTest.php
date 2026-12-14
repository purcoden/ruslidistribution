<?php

namespace Tests\Feature\Quotations;

use App\Modules\Quotations\Models\RateInquiry;
use App\Support\Enums\Role;

class RateInquiryTest extends QuotationTestCase
{
    private function form(int $customerId, array $override = []): array
    {
        return $override + ['customer_id' => $customerId, 'service_type' => 'ocean_fcl', 'origin' => 'Tanjung Priok', 'destination' => 'Tanjung Perak', 'cargo' => 'Spare part 12 ton', 'volume' => '1 x 40HC'];
    }

    public function test_sales_create_inquiry_and_it_starts_open_with_branch_of_customer(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);

        $this->actingAs($sales)->post(route('rate-inquiries.store'), $this->form($customer->id))->assertRedirect();

        $i = $this->inCompany('BGT', fn () => RateInquiry::query()->sole());
        $this->assertSame('open', $i->status->value);
        $this->assertSame($sales->id, $i->requested_by);
        $this->assertSame($customer->branch_id, $i->branch_id);
    }

    public function test_validation_and_customer_visibility(): void
    {
        $sales = $this->sales();
        $foreign = $this->customerFor($this->sales());

        $this->actingAs($sales)->post(route('rate-inquiries.store'), ['customer_id' => $foreign->id])->assertSessionHasErrors(['service_type', 'origin', 'destination', 'cargo']);
        $this->actingAs($sales)->post(route('rate-inquiries.store'), $this->form($foreign->id))->assertForbidden();
        $this->actingAs($sales)->post(route('rate-inquiries.store'), $this->form($this->customerFor($sales)->id, ['service_type' => 'roket']))->assertSessionHasErrors('service_type');
    }

    public function test_supervisor_answers_and_sales_turns_it_into_a_prefilled_quotation(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $this->actingAs($sales)->post(route('rate-inquiries.store'), $this->form($customer->id));
        $inquiry = $this->inCompany('BGT', fn () => RateInquiry::query()->sole());

        $this->actingAs($sales)->patch(route('rate-inquiries.answer', $inquiry), ['answer_cost' => 7000000])->assertForbidden();

        $supervisor = $this->supervisor();
        $this->actingAs($supervisor)->patch(route('rate-inquiries.answer', $inquiry), ['answer_cost' => 0])->assertSessionHasErrors('answer_cost');
        $this->actingAs($supervisor)->patch(route('rate-inquiries.answer', $inquiry), ['answer_cost' => 7000000, 'answer_notes' => 'All-in', 'valid_until' => now()->addWeek()->format('Y-m-d')])->assertSessionHas('status');

        $fresh = $this->inCompany('BGT', fn () => RateInquiry::query()->sole());
        $this->assertSame('answered', $fresh->status->value);
        $this->assertSame(7_000_000, $fresh->answer_cost);
        $this->assertSame($supervisor->id, $fresh->answered_by);

        $this->actingAs($sales)->get(route('rate-inquiries.show', $inquiry))->assertSee('7.000.000')->assertSee('Buat quotation');
        $this->actingAs($sales)->get(route('quotations.create', ['rate_inquiry_id' => $inquiry->id]))->assertOk()
            ->assertSee('Tanjung Priok → Tanjung Perak', false)->assertSee('7000000', false);
    }

    public function test_unanswered_inquiry_does_not_prefill_a_quotation(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $this->actingAs($sales)->post(route('rate-inquiries.store'), $this->form($customer->id));
        $inquiry = $this->inCompany('BGT', fn () => RateInquiry::query()->sole());

        $this->actingAs($sales)->get(route('quotations.create', ['rate_inquiry_id' => $inquiry->id]))->assertOk()->assertDontSee('Tanjung Priok');
    }

    public function test_closed_inquiry_cannot_be_answered_and_only_branch_staff_close(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $this->actingAs($sales)->post(route('rate-inquiries.store'), $this->form($customer->id));
        $inquiry = $this->inCompany('BGT', fn () => RateInquiry::query()->sole());

        $this->actingAs($this->supervisor('BGT', 'SBY'))->patch(route('rate-inquiries.close', $inquiry))->assertForbidden();
        $this->actingAs($this->supervisor())->patch(route('rate-inquiries.close', $inquiry))->assertSessionHas('status');
        $this->actingAs($this->supervisor())->patch(route('rate-inquiries.answer', $inquiry), ['answer_cost' => 5000000])->assertSessionHasErrors('status');
    }

    public function test_list_scope_and_company_isolation(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $this->actingAs($a)->post(route('rate-inquiries.store'), $this->form($this->customerFor($a, 'BGT', ['name' => 'PT Punya A'])->id, ['origin' => 'Asal-A']));
        $this->actingAs($b)->post(route('rate-inquiries.store'), $this->form($this->customerFor($b, 'BGT', ['name' => 'PT Punya B'])->id, ['origin' => 'Asal-B']));
        $o = $this->sales('BNX');
        $this->actingAs($o)->post(route('rate-inquiries.store'), $this->form($this->customerFor($o, 'BNX')->id, ['origin' => 'Asal-BNX']));

        $this->actingAs($a)->get(route('rate-inquiries.index'))->assertSee('Asal-A')->assertDontSee('Asal-B')->assertDontSee('Asal-BNX');
        $this->actingAs($this->supervisor())->get(route('rate-inquiries.index'))->assertSee('Asal-A')->assertSee('Asal-B')->assertDontSee('Asal-BNX');
        $inquiryB = $this->inCompany('BGT', fn () => RateInquiry::query()->where('origin', 'Asal-B')->sole());
        $this->actingAs($a)->get(route('rate-inquiries.show', $inquiryB))->assertForbidden();
    }

    public function test_sla_cards_count_overdue_open_requests_and_average_response_time(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        config(['crm.rate_inquiry.sla_hours' => 4]);

        $make = fn (array $at) => $this->inCompany('BGT', function () use ($sales, $customer, $at) {
            $i = new RateInquiry(['customer_id' => $customer->id, 'requested_by' => $sales->id, 'service_type' => 'ocean_fcl', 'origin' => 'A', 'destination' => 'B', 'cargo' => 'X']);
            $i->forceFill($at + ['branch_id' => $customer->branch_id])->save();

            return $i;
        });

        $make(['created_at' => now()->subHours(6)]);                                              // terbuka, lewat SLA
        $make(['created_at' => now()->subHour()]);                                                // terbuka, masih dalam SLA
        $make(['created_at' => now()->subHours(3), 'status' => 'answered', 'answered_at' => now()->subHours(2)->subMinutes(0)]); // 60 mnt
        $make(['created_at' => now()->subHours(10), 'status' => 'answered', 'answered_at' => now()->subHours(2)]);                // 480 mnt

        $response = $this->actingAs($sales)->get(route('rate-inquiries.index'))->assertOk();

        $response->assertSee('Lewat SLA (4 jam)')->assertViewHas('overdue', 1)->assertViewHas('answered30', 2)->assertViewHas('avgMinutes', 270)->assertViewHas('withinSlaPct', 50);
        $response->assertSee('Lewat SLA', false);
    }

    public function test_list_page_has_the_request_form_beside_it_only_for_those_who_can_create(): void
    {
        $sales = $this->sales();
        $this->customerFor($sales);

        $this->actingAs($sales)->get(route('rate-inquiries.index'))->assertOk()->assertSee('Catat permintaan baru')->assertSee('name="origin"', false);
        $this->actingAs($this->userWith(['BGT' => Role::Direksi]))->get(route('rate-inquiries.index'))->assertOk()->assertDontSee('Catat permintaan baru');
    }
}
