<?php

namespace Tests\Feature\Pipeline;

use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Modules\Pipeline\Models\LeadSource;
use App\Modules\Pipeline\Models\Opportunity;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class PipelineBoardTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    private function opportunity(string $company, string $customerName, array $attributes = []): Opportunity
    {
        return $this->inCompany($company, fn () => Opportunity::factory()->create($attributes + [
            'customer_id' => Customer::factory()->create(['name' => $customerName])->id,
        ]));
    }

    public function test_board_shows_one_column_per_stage_with_cards(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $this->opportunity('BGT', 'PT Kartu Satu', ['owner_id' => $manager->id, 'stage' => 'negotiation', 'est_value_idr' => 1_250_000_000]);

        $page = $this->actingAs($manager)->get('/pipeline')->assertOk();

        foreach (['New Lead', 'Contacted / Qualified', 'Field Visit Scheduled', 'Quotation Sent', 'Negotiation', 'Closed Won', 'Closed Lost'] as $label) {
            $page->assertSee($label);
        }

        $page->assertSee('PT Kartu Satu')->assertSee('Rp 1.250 jt');
    }

    public function test_sales_only_see_their_own_cards(): void
    {
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $dimas = $this->userWith(['BGT' => Role::Sales]);
        $this->opportunity('BGT', 'PT Kartu Ayu', ['owner_id' => $ayu->id]);
        $this->opportunity('BGT', 'PT Kartu Dimas', ['owner_id' => $dimas->id]);

        $this->actingAs($ayu)->get('/pipeline')->assertSee('PT Kartu Ayu')->assertDontSee('PT Kartu Dimas');
    }

    public function test_unassigned_leads_stay_in_the_inbox_and_off_the_board(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $this->opportunity('BGT', 'PT Belum Ditugaskan', ['owner_id' => null]);

        $this->actingAs($manager)->get('/pipeline')->assertDontSee('PT Belum Ditugaskan')->assertSee('1 lead menunggu penugasan');
        $this->get('/leads')->assertSee('PT Belum Ditugaskan');
    }

    public function test_other_companies_never_show_up(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $this->opportunity('BNX', 'PT Kartu Binex', ['owner_id' => $manager->id]);

        $this->actingAs($manager)->get('/pipeline')->assertDontSee('PT Kartu Binex');
    }

    public function test_old_closed_cards_are_hidden_but_recent_ones_are_shown(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $this->opportunity('BGT', 'PT Menang Baru', ['owner_id' => $manager->id, 'stage' => 'won', 'closed_at' => now()->subDays(3)]);
        $this->opportunity('BGT', 'PT Menang Lama', ['owner_id' => $manager->id, 'stage' => 'won', 'closed_at' => now()->subDays(45)]);

        $this->actingAs($manager)->get('/pipeline')->assertSee('PT Menang Baru')->assertDontSee('PT Menang Lama');
    }

    public function test_filters_by_search_owner_and_source(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $referral = LeadSource::query()->where('name', 'Referral')->firstOrFail();
        $this->opportunity('BGT', 'PT Cari Aku', ['owner_id' => $ayu->id, 'source_id' => $referral->id]);
        $this->opportunity('BGT', 'PT Bukan Aku', ['owner_id' => $manager->id]);

        $this->actingAs($manager);
        $this->get('/pipeline?q=cari')->assertSee('PT Cari Aku')->assertDontSee('PT Bukan Aku');
        $this->get("/pipeline?owner_id={$ayu->id}")->assertSee('PT Cari Aku')->assertDontSee('PT Bukan Aku');
        $this->get("/pipeline?source_id={$referral->id}")->assertSee('PT Cari Aku')->assertDontSee('PT Bukan Aku');
        $this->get('/pipeline?q=%25')->assertOk();
    }

    public function test_cards_show_the_lead_source(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $this->opportunity('BGT', 'PT Bersumber', ['owner_id' => $manager->id, 'source_id' => LeadSource::query()->where('name', 'Website')->value('id')]);

        $this->actingAs($manager)->get('/pipeline')->assertSee('Sumber: Website');
    }

    public function test_drag_and_drop_is_only_enabled_for_users_who_can_move_cards(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $direksi = $this->userWith(['BGT' => Role::Direksi]);

        $this->actingAs($manager)->get('/pipeline')->assertSee('canMove: true', false);
        $this->actingAs($direksi)->get('/pipeline')->assertSee('canMove: false', false);
    }

    public function test_creating_a_lead_for_a_new_customer_lands_in_the_inbox(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);

        $this->actingAs($manager)->post('/opportunities', [
            'title' => 'FCL 40ft Shanghai', 'customer_name' => 'PT Customer Anyar', 'customer_city' => 'Bekasi',
            'contact_name' => 'Rani', 'contact_phone' => '0813 5555 6666', 'service_types' => ['ocean_fcl', 'trucking'],
            'est_value_idr' => '1.500.000.000',
        ])->assertRedirect();

        $this->inCompany('BGT', function () {
            $lead = Opportunity::query()->with('customer.contacts')->firstOrFail();
            $this->assertNull($lead->owner_id);
            $this->assertSame('new', $lead->stage->value);
            $this->assertSame(1_500_000_000, $lead->est_value_idr);
            $this->assertSame(['ocean_fcl', 'trucking'], $lead->service_types);
            $this->assertSame('PT Customer Anyar', $lead->customer->name);
            $this->assertSame('6281355556666', $lead->customer->contacts[0]->phone_e164);
            $this->assertSame(1, $lead->history()->count());
        });
    }

    public function test_sales_always_own_the_leads_they_create(): void
    {
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $other = $this->userWith(['BGT' => Role::Sales]);

        $this->actingAs($sales)->post('/opportunities', ['title' => 'Lead sales', 'customer_name' => 'PT Milik Sales', 'owner_id' => $other->id])->assertRedirect();

        $lead = $this->inCompany('BGT', fn () => Opportunity::query()->with('customer')->firstOrFail());
        $this->assertSame($sales->id, $lead->owner_id);
        $this->assertSame($this->branchOf('BGT', 'JKT')->id, $lead->branch_id);
    }

    public function test_a_lead_for_an_existing_customer_does_not_create_a_second_customer(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $customer = $this->inCompany('BGT', fn () => Customer::factory()->create());

        $this->actingAs($manager)->post('/opportunities', ['title' => 'Order baru', 'customer_id' => $customer->id])->assertRedirect();

        $this->assertSame(1, $this->inCompany('BGT', fn () => Customer::query()->count()));
        $this->assertSame($customer->id, $this->inCompany('BGT', fn () => Opportunity::query()->firstOrFail()->customer_id));
    }

    public function test_a_lead_cannot_be_attached_to_a_customer_of_another_company_or_another_owner(): void
    {
        $sales = $this->userWith(['BGT' => Role::Sales]);
        $other = $this->userWith(['BGT' => Role::Sales]);
        $foreign = $this->inCompany('BNX', fn () => Customer::factory()->create());
        $theirs = $this->inCompany('BGT', fn () => Customer::factory()->create(['owner_id' => $other->id]));

        $this->actingAs($sales)->post('/opportunities', ['title' => 'x', 'customer_id' => $foreign->id])->assertSessionHasErrors('customer_id');
        $this->post('/opportunities', ['title' => 'x', 'customer_id' => $theirs->id])->assertForbidden();
    }

    public function test_new_lead_with_a_similar_customer_warns_first(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Sudah Ada']));
        $payload = ['title' => 'Lead', 'customer_name' => 'Sudah Ada, PT'];

        $this->actingAs($manager)->post('/opportunities', $payload)->assertSessionHas('duplicates');
        $this->assertSame(0, $this->inCompany('BGT', fn () => Opportunity::query()->count()));

        $this->post('/opportunities', $payload + ['confirm_duplicate' => '1'])->assertRedirect();
        $this->assertSame(1, $this->inCompany('BGT', fn () => Opportunity::query()->count()));
    }

    public function test_opportunity_validation_messages(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);

        $this->actingAs($manager)->post('/opportunities', ['title' => ''])
            ->assertSessionHasErrors(['title' => 'Judul opportunity wajib diisi.', 'customer_name' => 'Pilih customer yang ada atau isi nama customer baru.']);
        $this->post('/opportunities', ['title' => 'x', 'customer_name' => 'y', 'service_types' => ['terbang']])->assertSessionHasErrors('service_types.0');
    }

    public function test_detail_page_shows_history_and_the_move_form_only_to_editors(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $direksi = $this->userWith(['BGT' => Role::Direksi]);
        $opportunity = $this->opportunity('BGT', 'PT Detail', ['owner_id' => $manager->id]);

        $this->actingAs($manager)->post("/opportunities/{$opportunity->id}/transition", ['stage' => 'contacted', 'note' => 'Halo']);

        $this->actingAs($manager)->get("/opportunities/{$opportunity->id}")->assertOk()->assertSee('New Lead → Contacted / Qualified')->assertSee('Pindah tahap');
        $this->actingAs($direksi)->get("/opportunities/{$opportunity->id}")->assertOk()->assertDontSee('Pindah tahap');
    }

    public function test_updating_opportunity_details(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $opportunity = $this->opportunity('BGT', 'PT Ubah', ['owner_id' => $manager->id]);

        $this->actingAs($manager)->patch("/opportunities/{$opportunity->id}", ['title' => 'Judul baru', 'est_value_idr' => '2.000.000', 'service_types' => ['air']])->assertRedirect();

        $fresh = $this->inCompany('BGT', fn () => Opportunity::query()->findOrFail($opportunity->id));
        $this->assertSame(['Judul baru', 2_000_000, ['air']], [$fresh->title, $fresh->est_value_idr, $fresh->service_types]);
        $this->assertSame('new', $fresh->stage->value, 'Tahap tidak boleh berubah lewat form detail.');
    }

    public function test_filters_by_branch_service_and_tier_and_offers_a_table_view(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $mk = function (string $name, string $tier, array $services) use ($sales) {
            return $this->inCompany('BGT', function () use ($name, $tier, $services, $sales) {
                $c = Customer::factory()->create(['name' => $name, 'tier' => $tier, 'owner_id' => $sales->id, 'branch_id' => $this->branchOf('BGT', 'JKT')->id]);

                return Opportunity::factory()->create(['customer_id' => $c->id, 'owner_id' => $sales->id, 'branch_id' => $c->branch_id, 'service_types' => $services]);
            });
        };
        $mk('PT Laut Tier A', 'A', ['ocean_fcl']);
        $mk('PT Udara Tier B', 'B', ['air']);

        $this->actingAs($manager);
        $this->get(route('pipeline.index', ['service' => 'air']))->assertSee('PT Udara Tier B')->assertDontSee('PT Laut Tier A');
        $this->get(route('pipeline.index', ['tier' => 'A']))->assertSee('PT Laut Tier A')->assertDontSee('PT Udara Tier B');
        $this->get(route('pipeline.index', ['branch_id' => $this->branchOf('BGT', 'SBY')->id]))->assertDontSee('PT Laut Tier A');
        $this->get(route('pipeline.index', ['view' => 'table']))->assertSee('<table', false)->assertSee('PT Laut Tier A')->assertSee('Tahap');
        $this->get(route('pipeline.index', ['tier' => 'Z']))->assertSessionHasErrors('tier');
        $this->get(route('pipeline.index'))->assertSee('2 opportunity ditampilkan')->assertSee('Distribusi lead')->assertSee('Wajib ada jadwal kunjungan');
    }

    public function test_mobile_list_has_stage_chips_contact_actions_and_a_move_picker(): void
    {
        $sales = $this->userWith(['BGT' => Role::Sales]);
        $o = $this->opportunity('BGT', 'PT Mobile Satu', ['owner_id' => $sales->id, 'stage' => 'contacted']);
        $this->inCompany('BGT', fn () => Contact::factory()->create(['customer_id' => $o->customer_id, 'is_primary' => true, 'whatsapp_e164' => '628123456789', 'phone_e164' => '62215550123']));

        $page = $this->actingAs($sales)->get('/pipeline')->assertOk();

        $page->assertSee('Pipeline saya', false)->assertSee('role="tablist"', false)->assertSee('https://wa.me/628123456789', false)->assertSee('tel:+62215550123', false)
            ->assertSee('Pindah tahap')->assertSee('mobileMove(', false)->assertSee('Contacted / Qualified · 1');
    }

    public function test_mobile_picker_is_hidden_for_users_who_cannot_move_cards(): void
    {
        $direksi = $this->userWith(['BGT' => Role::Direksi]);
        $this->opportunity('BGT', 'PT Hanya Lihat', ['owner_id' => $direksi->id]);

        $this->actingAs($direksi)->get('/pipeline')->assertOk()->assertSee('PT Hanya Lihat')->assertDontSee('mobileMove(', false);
    }
}
