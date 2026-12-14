<?php

namespace Tests\Feature\Customers;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class CustomerCrudTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    private function customer(string $company, array $attributes = []): Customer
    {
        return $this->inCompany($company, fn () => Customer::factory()->create($attributes));
    }

    public function test_sales_only_see_their_own_customers_while_managers_see_all(): void
    {
        $ayu = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $dimas = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $manager = $this->userWith(['BGT' => [Role::Manager, 'JKT']]);
        $this->customer('BGT', ['name' => 'PT Milik Ayu', 'owner_id' => $ayu->id]);
        $this->customer('BGT', ['name' => 'PT Milik Dimas', 'owner_id' => $dimas->id]);

        $this->actingAs($ayu)->get('/customers')->assertOk()->assertSee('PT Milik Ayu')->assertDontSee('PT Milik Dimas');
        $this->actingAs($manager)->get('/customers')->assertOk()->assertSee('PT Milik Ayu')->assertSee('PT Milik Dimas');
    }

    public function test_customers_of_another_company_are_not_reachable(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $foreign = $this->customer('BNX', ['name' => 'PT Milik Binex']);

        $this->actingAs($manager)->get('/customers')->assertDontSee('PT Milik Binex');
        $this->get("/customers/{$foreign->id}")->assertNotFound();
        $this->put("/customers/{$foreign->id}", ['name' => 'x', 'entity_type' => 'company'])->assertNotFound();
    }

    public function test_sales_cannot_open_or_change_customers_owned_by_others(): void
    {
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $dimas = $this->userWith(['BGT' => Role::Sales]);
        $theirs = $this->customer('BGT', ['owner_id' => $dimas->id]);

        $this->actingAs($ayu)->get("/customers/{$theirs->id}")->assertForbidden();
        $this->get("/customers/{$theirs->id}/edit")->assertForbidden();
        $this->delete("/customers/{$theirs->id}")->assertForbidden();
    }

    public function test_manager_can_only_change_customers_of_their_own_branch(): void
    {
        $manager = $this->userWith(['BGT' => [Role::Manager, 'JKT']]);
        $jakarta = $this->customer('BGT', ['branch_id' => $this->branchOf('BGT', 'JKT')->id]);
        $surabaya = $this->customer('BGT', ['branch_id' => $this->branchOf('BGT', 'SBY')->id]);

        $this->actingAs($manager)->get("/customers/{$surabaya->id}")->assertOk();
        $this->get("/customers/{$jakarta->id}/edit")->assertOk();
        $this->get("/customers/{$surabaya->id}/edit")->assertForbidden();
        $this->put("/customers/{$surabaya->id}", ['name' => 'Diubah', 'entity_type' => 'company'])->assertForbidden();
    }

    public function test_direksi_can_view_but_not_change(): void
    {
        $direksi = $this->userWith(['BGT' => Role::Direksi]);
        $customer = $this->customer('BGT');

        $this->actingAs($direksi)->get("/customers/{$customer->id}")->assertOk();
        $this->get('/customers/create')->assertForbidden();
        $this->get("/customers/{$customer->id}/edit")->assertForbidden();
    }

    public function test_creating_a_customer_with_a_first_contact(): void
    {
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $colleague = $this->userWith(['BGT' => [Role::Sales, 'SBY']]);

        $this->actingAs($sales)->post('/customers', [
            'entity_type' => 'company', 'name' => 'PT Baru Sejahtera', 'npwp' => '01.234.567.8-901.234',
            'tier' => 'A', 'main_ports' => 'Tanjung Priok, Tanjung Perak', 'transport_modes' => ['sea'],
            'contact_name' => 'Budi', 'contact_phone' => '0812-3456-7890', 'contact_email' => 'BUDI@Contoh.co.id',
            // Sales tidak boleh memilih owner atau cabang sendiri.
            'owner_id' => $colleague->id, 'branch_id' => $this->branchOf('BGT', 'SBY')->id,
        ])->assertRedirect();

        $customer = $this->inCompany('BGT', fn () => Customer::query()->with('contacts')->where('name', 'PT Baru Sejahtera')->firstOrFail());

        $this->assertSame('012345678901234', $customer->npwp);
        $this->assertSame($sales->id, $customer->owner_id);
        $this->assertSame($this->branchOf('BGT', 'JKT')->id, $customer->branch_id);
        $this->assertSame(['Tanjung Priok', 'Tanjung Perak'], $customer->main_ports);
        $this->assertSame(['sea'], $customer->transport_modes);
        $this->assertCount(1, $customer->contacts);
        $this->assertTrue($customer->contacts[0]->is_primary);
        $this->assertSame('6281234567890', $customer->contacts[0]->phone_e164);
        $this->assertSame('budi@contoh.co.id', $customer->contacts[0]->email);
    }

    public function test_validation_errors_are_reported_in_indonesian(): void
    {
        $sales = $this->userWith(['BGT' => Role::Sales]);
        $payload = ['entity_type' => 'company', 'name' => '', 'npwp' => '123', 'contact_phone' => 'abc', 'contact_email' => 'bukan-email'];

        $this->actingAs($sales)->from('/customers/create')->post('/customers', $payload)
            ->assertRedirect('/customers/create')
            ->assertSessionHasErrors(['name', 'npwp', 'contact_phone', 'contact_email']);

        $this->from('/customers/create')->followingRedirects()->post('/customers', $payload)
            ->assertSee('Nama wajib diisi.')
            ->assertSee('NPWP harus 15 atau 16 digit.')
            ->assertSee('Nomor telepon tidak valid.')
            ->assertSee('Format email PIC tidak valid.');
    }

    public function test_npwp_must_be_unique_within_a_company_but_not_across_companies(): void
    {
        $this->customer('BGT', ['npwp' => '012345678901234']);
        $manager = $this->userWith(['BGT' => Role::Manager, 'BNX' => Role::Manager]);
        $payload = ['entity_type' => 'company', 'name' => 'PT Lain', 'npwp' => '01.234.567.8-901.234'];

        $this->actingAs($manager)->post('/customers', $payload)->assertSessionHasErrors('npwp');

        $this->post('/company', ['company_id' => $this->company('BNX')->id]);
        $this->post('/customers', $payload)->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_similar_customers_trigger_a_warning_until_confirmed(): void
    {
        $existing = $this->customer('BGT', ['name' => 'PT Samudra Niaga Lestari']);
        $this->inCompany('BGT', fn () => Contact::factory()->create(['customer_id' => $existing->id, 'phone_e164' => '081234567890']));
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $payload = ['entity_type' => 'company', 'name' => 'Samudra Niaga Lestari, PT', 'contact_phone' => '+62 812-3456-7890'];

        $this->actingAs($manager)->post('/customers', $payload)
            ->assertSessionHas('duplicates', fn (array $matches) => $matches[0]['id'] === $existing->id && str_contains($matches[0]['reasons'], 'Nama sama') && str_contains($matches[0]['reasons'], 'Nomor telepon sama'));

        $this->assertSame(1, $this->inCompany('BGT', fn () => Customer::query()->count()));

        $this->post('/customers', $payload + ['confirm_duplicate' => '1'])->assertRedirect();
        $this->assertSame(2, $this->inCompany('BGT', fn () => Customer::query()->count()));
    }

    public function test_updating_and_soft_deleting_a_customer(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $customer = $this->customer('BGT', ['name' => 'PT Lama']);

        $this->actingAs($manager)->put("/customers/{$customer->id}", ['entity_type' => 'company', 'name' => 'PT Baru', 'status' => 'active', 'tier' => 'B'])
            ->assertRedirect("/customers/{$customer->id}");

        $fresh = $this->inCompany('BGT', fn () => Customer::query()->findOrFail($customer->id));
        $this->assertSame('PT Baru', $fresh->name);
        $this->assertSame('active', $fresh->status->value);

        $this->delete("/customers/{$customer->id}")->assertRedirect('/customers');
        $this->assertSame(0, $this->inCompany('BGT', fn () => Customer::query()->count()));
        $this->assertSame(1, $this->inCompany('BGT', fn () => Customer::onlyTrashed()->count()));
        $this->get("/customers/{$customer->id}")->assertNotFound();
    }

    public function test_search_and_filters(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $this->customer('BGT', ['name' => 'PT Alfa Kayu', 'city' => 'Jepara', 'tier' => 'A']);
        $this->customer('BGT', ['name' => 'PT Beta Baja', 'city' => 'Cikarang', 'tier' => 'B']);

        $this->actingAs($manager)->get('/customers?q=jepara')->assertSee('PT Alfa Kayu')->assertDontSee('PT Beta Baja');
        $this->get('/customers?tier=B')->assertSee('PT Beta Baja')->assertDontSee('PT Alfa Kayu');
        $this->get('/customers?q=%25')->assertOk();
    }

    public function test_contacts_keep_exactly_one_primary(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $customer = $this->customer('BGT');
        $this->actingAs($manager);

        $this->post("/customers/{$customer->id}/contacts", ['name' => 'Pertama', 'phone_e164' => '0811111111'])->assertRedirect();
        $this->post("/customers/{$customer->id}/contacts", ['name' => 'Kedua', 'phone_e164' => '0822222222', 'is_primary' => '1'])->assertRedirect();

        $contacts = fn () => $this->inCompany('BGT', fn () => Contact::query()->where('customer_id', $customer->id)->orderBy('id')->get());

        $this->assertSame([false, true], $contacts()->pluck('is_primary')->all());

        $this->delete("/customers/{$customer->id}/contacts/{$contacts()[1]->id}")->assertRedirect();
        $this->assertSame([true], $contacts()->pluck('is_primary')->all());
    }

    public function test_contact_of_another_customer_cannot_be_edited_through_this_one(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $mine = $this->customer('BGT');
        $other = $this->customer('BGT');
        $contact = $this->inCompany('BGT', fn () => Contact::factory()->create(['customer_id' => $other->id]));

        $this->actingAs($manager)->patch("/customers/{$mine->id}/contacts/{$contact->id}", ['name' => 'Dibajak'])->assertNotFound();
    }

    public function test_interactions_are_logged_on_the_timeline(): void
    {
        $sales = $this->userWith(['BGT' => Role::Sales]);
        $customer = $this->customer('BGT', ['owner_id' => $sales->id]);

        $this->actingAs($sales)->post("/customers/{$customer->id}/interactions", ['kind' => 'call', 'direction' => 'out', 'summary' => 'Bahas tarif FCL Shanghai'])->assertRedirect();

        $this->get("/customers/{$customer->id}")->assertOk()->assertSee('Bahas tarif FCL Shanghai')->assertSee('Telepon');
        $this->post("/customers/{$customer->id}/interactions", ['kind' => 'call', 'summary' => ''])->assertSessionHasErrors('summary');
        $this->post("/customers/{$customer->id}/interactions", ['kind' => 'call', 'summary' => 'x', 'occurred_at' => now()->addDay()->toDateTimeString()])->assertSessionHasErrors('occurred_at');
    }

    public function test_interactions_cannot_be_added_to_customers_the_user_cannot_see(): void
    {
        $sales = $this->userWith(['BGT' => Role::Sales]);
        $other = $this->userWith(['BGT' => Role::Sales]);
        $theirs = $this->customer('BGT', ['owner_id' => $other->id]);

        $this->actingAs($sales)->post("/customers/{$theirs->id}/interactions", ['kind' => 'note', 'summary' => 'Mengintip'])->assertForbidden();
    }

    public function test_customer_changes_are_audited(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $customer = $this->customer('BGT', ['name' => 'PT Lama']);

        $this->actingAs($manager)->put("/customers/{$customer->id}", ['entity_type' => 'company', 'name' => 'PT Baru']);

        $log = $this->inCompany('BGT', fn () => $customer->auditLogs()->where('action', 'updated')->firstOrFail());
        $this->assertSame($manager->id, $log->user_id);
        $this->assertEquals(['name' => 'PT Lama'], collect($log->old_values)->only('name')->all());
    }

    public function test_user_model_helper_is_not_leaking_unrelated_fixtures(): void
    {
        $this->assertSame(0, User::query()->count());
    }
}
