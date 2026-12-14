<?php

namespace Tests\Feature\Pipeline;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Pipeline\Support\LeadAssigner;
use App\Modules\Tasks\Models\Task;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class LeadInboxTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    private function lead(string $company = 'BGT', ?string $branch = null, array $attributes = [], string $name = 'PT Lead'): Opportunity
    {
        return $this->inCompany($company, fn () => Opportunity::factory()->create($attributes + [
            'owner_id' => null,
            'branch_id' => $branch ? $this->branchOf($company, $branch)->id : null,
            'customer_id' => Customer::factory()->create(['name' => $name])->id,
        ]));
    }

    private function owned(User $user, int $count): void
    {
        foreach (range(1, $count) as $ignored) {
            $this->inCompany('BGT', fn () => Opportunity::factory()->create(['owner_id' => $user->id]));
        }
    }

    public function test_inbox_lists_only_unassigned_open_leads_of_the_active_company(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $this->lead('BGT', null, [], 'PT Menunggu');
        $this->lead('BGT', null, ['owner_id' => $manager->id], 'PT Sudah Punya Sales');
        $this->lead('BGT', null, ['stage' => 'lost', 'closed_at' => now()], 'PT Sudah Ditutup');
        $this->lead('BNX', null, [], 'PT Milik Binex');

        $this->actingAs($manager)->get('/leads')->assertOk()
            ->assertSee('PT Menunggu')->assertDontSee('PT Sudah Punya Sales')->assertDontSee('PT Sudah Ditutup')->assertDontSee('PT Milik Binex');
    }

    public function test_assigning_sets_the_owner_pulls_the_customer_along_and_creates_a_first_task(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $lead = $this->lead();

        $this->actingAs($manager)->post("/leads/{$lead->id}/assign", ['owner_id' => $ayu->id])->assertRedirect();

        $this->inCompany('BGT', function () use ($lead, $ayu) {
            $fresh = Opportunity::query()->with('customer')->findOrFail($lead->id);
            $this->assertSame($ayu->id, $fresh->owner_id);
            $this->assertSame($ayu->id, $fresh->customer->owner_id);

            $task = Task::query()->where('opportunity_id', $lead->id)->firstOrFail();
            $this->assertSame($ayu->id, $task->assignee_id);
            $this->assertSame('rule:lead_assigned', $task->origin);
            $this->assertTrue($task->due_at->isFuture());
        });

        $this->get('/leads')->assertDontSee('PT Lead');
    }

    public function test_assigning_to_someone_outside_the_company_is_rejected(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $outsider = $this->userWith(['BNX' => Role::Sales]);
        $lead = $this->lead();

        $this->actingAs($manager)->post("/leads/{$lead->id}/assign", ['owner_id' => $outsider->id])->assertSessionHasErrors('owner_id');
        $this->post("/leads/{$lead->id}/assign", [])->assertSessionHasErrors('owner_id');

        $this->assertNull($this->inCompany('BGT', fn () => Opportunity::query()->findOrFail($lead->id)->owner_id));
    }

    public function test_inactive_memberships_cannot_receive_leads(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $left = $this->userWith(['BGT' => Role::Sales]);
        $left->memberships()->update(['active' => false]);
        $lead = $this->lead();

        $this->actingAs($manager)->post("/leads/{$lead->id}/assign", ['owner_id' => $left->id])->assertSessionHasErrors('owner_id');
    }

    public function test_sales_can_see_the_inbox_but_cannot_assign(): void
    {
        $sales = $this->userWith(['BGT' => Role::Sales]);
        $lead = $this->lead();

        $this->actingAs($sales)->get('/leads')->assertOk()->assertSee('PT Lead')->assertDontSee('Tugaskan semua sesuai saran');
        $this->post("/leads/{$lead->id}/assign", ['owner_id' => $sales->id])->assertForbidden();
        $this->post('/leads/assign-all')->assertForbidden();
    }

    public function test_leads_of_another_company_cannot_be_assigned(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $foreign = $this->lead('BNX');

        $this->actingAs($manager)->post("/leads/{$foreign->id}/assign", ['owner_id' => $ayu->id])->assertNotFound();
    }

    public function test_suggestion_picks_the_least_loaded_sales_in_the_same_branch(): void
    {
        $busy = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $free = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $elsewhere = $this->userWith(['BGT' => [Role::Sales, 'SBY']]);
        $this->owned($busy, 3);
        $this->owned($free, 1);
        $lead = $this->lead('BGT', 'JKT');

        $suggested = $this->inCompany('BGT', fn () => app(LeadAssigner::class)->suggest($lead));

        $this->assertSame($free->id, $suggested->id);
        $this->assertNotSame($elsewhere->id, $suggested->id);
    }

    public function test_suggestion_falls_back_to_all_sales_when_the_branch_has_none(): void
    {
        $only = $this->userWith(['BGT' => [Role::Sales, 'SBY']]);
        $lead = $this->lead('BGT', 'MDN');

        $this->assertSame($only->id, $this->inCompany('BGT', fn () => app(LeadAssigner::class)->suggest($lead))->id);
    }

    public function test_no_sales_means_no_suggestion(): void
    {
        $lead = $this->lead();

        $this->assertNull($this->inCompany('BGT', fn () => app(LeadAssigner::class)->suggest($lead)));
    }

    public function test_closed_leads_cannot_be_assigned_and_inactive_users_are_not_candidates(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $ghost = $this->userWith(['BGT' => Role::Sales], ['active' => false]);
        $lead = $this->lead();

        $candidates = $this->inCompany('BGT', fn () => app(LeadAssigner::class)->candidates());
        $this->assertNotContains($ghost->id, $candidates->modelKeys());

        $closed = $this->lead('BGT', null, ['stage' => 'lost', 'closed_at' => now()]);
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $this->actingAs($manager)->post("/leads/{$closed->id}/assign", ['owner_id' => $ayu->id])->assertSessionHasErrors('owner_id');
        $this->assertNotNull($lead);
    }

    public function test_assign_all_spreads_leads_evenly_by_workload(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $dimas = $this->userWith(['BGT' => Role::Sales]);
        $this->owned($ayu, 2);

        foreach (['A', 'B', 'C', 'D'] as $suffix) {
            $this->lead('BGT', null, [], "PT Lead {$suffix}");
        }

        $this->actingAs($manager)->post('/leads/assign-all')->assertRedirect();

        $count = fn (User $u) => $this->inCompany('BGT', fn () => Opportunity::query()->where('owner_id', $u->id)->count());
        // Ayu sudah 2: Dimas mendapat 3 dari 4 lead baru sampai bebannya sejajar.
        $this->assertSame([3, 3], [$count($ayu), $count($dimas)]);
        $this->assertSame(0, $this->inCompany('BGT', fn () => Opportunity::query()->unassigned()->count()));
    }

    public function test_assign_all_with_no_sales_skips_everything_without_error(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $this->lead();

        $this->actingAs($manager)->post('/leads/assign-all')->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, '0 lead ditugaskan') && str_contains($s, 'dilewati'));
    }

    public function test_overdue_leads_are_flagged(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $lead = $this->lead('BGT', null, [], 'PT Lama Menunggu');
        $this->inCompany('BGT', fn () => Opportunity::query()->whereKey($lead->id)->update(['created_at' => now()->subHours(6)]));

        $this->actingAs($manager)->get('/leads')->assertSee('lewat batas')->assertSee('Lewat batas 4 jam');
    }

    public function test_an_assigned_lead_can_now_move_through_the_pipeline(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $lead = $this->lead();

        $this->actingAs($manager)->postJson("/opportunities/{$lead->id}/transition", ['stage' => 'contacted'])->assertStatus(422);
        $this->post("/leads/{$lead->id}/assign", ['owner_id' => $ayu->id]);
        $this->postJson("/opportunities/{$lead->id}/transition", ['stage' => 'contacted'])->assertOk();
    }

    public function test_inbox_explains_the_suggestion_and_lists_rules_and_sources(): void
    {
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $this->owned($sales, 2);
        $this->lead('BGT', 'JKT');

        $this->actingAs($this->userWith(['BGT' => [Role::Manager, 'JKT']]))->get(route('leads.inbox'))->assertOk()
            ->assertSee('Saran sistem')->assertSee('cabang sama, beban 2')->assertSee('Aturan pembagian')->assertSee('Menunggu per sumber')->assertSee('Batas penugasan 4 jam');
    }

    public function test_overdue_leads_notify_branch_supervisors_once(): void
    {
        $supervisorJkt = $this->userWith(['BGT' => [Role::Supervisor, 'JKT']]);
        $supervisorSby = $this->userWith(['BGT' => [Role::Supervisor, 'SBY']]);
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $overdue = $this->lead('BGT', 'JKT', ['created_at' => now()->subHours(5)]);
        $fresh = $this->lead('BGT', 'JKT', ['created_at' => now()->subHour()], 'PT Baru');
        $assigned = $this->lead('BGT', 'JKT', ['created_at' => now()->subHours(9), 'owner_id' => $sales->id], 'PT Sudah');

        $this->artisan('leads:overdue')->assertSuccessful();

        $this->assertSame(1, $supervisorJkt->notifications()->get()->where('data.type', 'lead_overdue')->count());
        $this->assertSame(0, $supervisorSby->notifications()->get()->where('data.type', 'lead_overdue')->count());
        $this->assertNotNull($this->inCompany('BGT', fn () => $overdue->fresh()->lead_sla_notified_at));
        $this->assertNull($this->inCompany('BGT', fn () => $fresh->fresh()->lead_sla_notified_at));
        $this->assertNull($this->inCompany('BGT', fn () => $assigned->fresh()->lead_sla_notified_at));

        $this->artisan('leads:overdue')->assertSuccessful();
        $this->assertSame(1, $supervisorJkt->notifications()->get()->where('data.type', 'lead_overdue')->count());
    }
}
