<?php

namespace Tests\Feature\Visits;

use App\Modules\Customers\Models\Customer;
use App\Modules\Visits\Models\LocationCorrection;
use App\Support\Enums\Role;

class LocationCorrectionTest extends VisitTestCase
{
    public function test_sales_cannot_change_customer_coordinates_directly(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);

        $this->actingAs($sales)->patch(route('customers.update', $customer), [
            'entity_type' => 'company', 'name' => $customer->name, 'lat' => 10, 'lng' => 10,
        ])->assertRedirect();

        $fresh = $this->inCompany('BGT', fn () => Customer::query()->findOrFail($customer->id));
        $this->assertEqualsWithDelta(self::LAT, (float) $fresh->lat, 0.00001);
        $this->assertEqualsWithDelta(self::LNG, (float) $fresh->lng, 0.00001);
    }

    public function test_sales_request_goes_to_pending_and_does_not_move_the_point(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales, 'BGT', ['lat' => null, 'lng' => null]);

        $this->actingAs($sales)->post(route('corrections.store', $customer), ['lat' => -6.25, 'lng' => 106.9, 'note' => 'Gudang di belakang'])
            ->assertSessionHas('status', 'Pengajuan lokasi dikirim ke supervisor.');

        $this->assertNull($this->inCompany('BGT', fn () => Customer::query()->findOrFail($customer->id)->lat));
        $this->assertSame('pending', $this->inCompany('BGT', fn () => LocationCorrection::query()->sole()->status));

        // Satu pengajuan terbuka per customer.
        $this->actingAs($sales)->post(route('corrections.store', $customer), ['lat' => -6.3, 'lng' => 106.9])->assertSessionHasErrors('lat');
        $this->assertSame(1, $this->inCompany('BGT', fn () => LocationCorrection::query()->count()));
    }

    public function test_supervisor_approves_and_the_customer_point_is_updated(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales, 'BGT', ['lat' => null, 'lng' => null]);
        $this->actingAs($sales)->post(route('corrections.store', $customer), ['lat' => -6.25, 'lng' => 106.9]);
        $correction = $this->inCompany('BGT', fn () => LocationCorrection::query()->sole());

        $this->actingAs($this->supervisor())->get(route('corrections.index'))->assertOk()->assertSee($customer->name);
        $this->actingAs($this->supervisor())->patch(route('corrections.update', $correction), ['decision' => 'approve'])->assertSessionHas('status');

        $fresh = $this->inCompany('BGT', fn () => Customer::query()->findOrFail($customer->id));
        $this->assertEqualsWithDelta(-6.25, (float) $fresh->lat, 0.00001);
        $this->assertEqualsWithDelta(106.9, (float) $fresh->lng, 0.00001);

        $this->actingAs($this->supervisor())->patch(route('corrections.update', $correction), ['decision' => 'reject'])->assertSessionHasErrors('decision');
    }

    public function test_rejection_leaves_the_point_unchanged(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $this->actingAs($sales)->post(route('corrections.store', $customer), ['lat' => -6.25, 'lng' => 106.9]);
        $correction = $this->inCompany('BGT', fn () => LocationCorrection::query()->sole());

        $this->actingAs($this->supervisor())->patch(route('corrections.update', $correction), ['decision' => 'reject']);

        $this->assertEqualsWithDelta(self::LAT, (float) $this->inCompany('BGT', fn () => Customer::query()->findOrFail($customer->id)->lat), 0.00001);
        $this->assertSame('rejected', $this->inCompany('BGT', fn () => LocationCorrection::query()->sole()->status));
    }

    public function test_approvers_apply_their_own_request_immediately(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales, 'BGT', ['lat' => null, 'lng' => null]);

        $this->actingAs($this->supervisor())->post(route('corrections.store', $customer), ['lat' => -6.25, 'lng' => 106.9])
            ->assertSessionHas('status', 'Lokasi customer diperbarui.');

        $this->assertEqualsWithDelta(-6.25, (float) $this->inCompany('BGT', fn () => Customer::query()->findOrFail($customer->id)->lat), 0.00001);
    }

    public function test_supervisor_of_another_branch_and_sales_cannot_decide(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $this->actingAs($sales)->post(route('corrections.store', $customer), ['lat' => -6.25, 'lng' => 106.9]);
        $correction = $this->inCompany('BGT', fn () => LocationCorrection::query()->sole());

        $this->actingAs($this->supervisor('BGT', 'SBY'))->patch(route('corrections.update', $correction), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->sales())->patch(route('corrections.update', $correction), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->sales())->get(route('corrections.index'))->assertForbidden();
        $this->actingAs($sales)->patch(route('corrections.update', $correction), ['decision' => 'approve'])->assertForbidden();
    }

    public function test_coordinates_are_validated_and_customers_must_be_visible(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales);
        $foreign = $this->customerFor($this->sales());

        $this->actingAs($sales)->post(route('corrections.store', $customer), ['lat' => 95, 'lng' => 106.9])->assertSessionHasErrors('lat');
        $this->actingAs($sales)->post(route('corrections.store', $customer), [])->assertSessionHasErrors(['lat', 'lng']);
        $this->actingAs($sales)->post(route('corrections.store', $foreign), ['lat' => -6.25, 'lng' => 106.9])->assertForbidden();
        $this->actingAs($this->userWith(['BGT' => Role::Direksi]))->post(route('corrections.store', $customer), ['lat' => -6.25, 'lng' => 106.9])->assertForbidden();
    }

    public function test_corrections_do_not_leak_across_companies(): void
    {
        $other = $this->sales('BNX');
        $customer = $this->customerFor($other, 'BNX');
        $this->actingAs($other)->post(route('corrections.store', $customer), ['lat' => -6.25, 'lng' => 106.9]);

        $this->actingAs($this->supervisor())->get(route('corrections.index'))->assertOk()->assertDontSee($customer->name);
    }
}
