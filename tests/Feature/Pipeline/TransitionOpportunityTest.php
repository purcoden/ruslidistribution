<?php

namespace Tests\Feature\Pipeline;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Pipeline\Actions\TransitionOpportunity;
use App\Modules\Pipeline\Models\LostReason;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Pipeline\Support\PipelineRuleException;
use App\Modules\Tasks\Models\Task;
use App\Support\Enums\OpportunityStage as Stage;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class TransitionOpportunityTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        $this->sales = $this->userWith(['BGT' => Role::Sales]);
    }

    private function opportunity(array $attributes = []): Opportunity
    {
        return $this->inCompany('BGT', fn () => Opportunity::factory()->create($attributes + ['owner_id' => $this->sales->id]));
    }

    private function move(Opportunity $opportunity, Stage $to, array $input = []): Opportunity
    {
        return $this->inCompany('BGT', fn () => app(TransitionOpportunity::class)->handle($opportunity->fresh(), $to, $this->sales, $input));
    }

    private function fresh(Opportunity $opportunity): Opportunity
    {
        return $this->inCompany('BGT', fn () => Opportunity::query()->with('customer')->findOrFail($opportunity->id));
    }

    public function test_a_normal_move_updates_the_stage_and_writes_history(): void
    {
        $opportunity = $this->opportunity();

        $this->move($opportunity, Stage::Contacted, ['note' => 'Sudah ditelepon']);

        $this->assertSame(Stage::Contacted, $this->fresh($opportunity)->stage);

        $history = $this->inCompany('BGT', fn () => $opportunity->history()->get());
        $this->assertCount(1, $history);
        $this->assertSame([Stage::New, Stage::Contacted], [$history[0]->from_stage, $history[0]->to_stage]);
        $this->assertSame($this->sales->id, $history[0]->changed_by);
        $this->assertSame('Sudah ditelepon', $history[0]->note);
    }

    public function test_moving_to_the_same_stage_changes_nothing(): void
    {
        $opportunity = $this->opportunity();

        $this->move($opportunity, Stage::New);

        $this->assertSame(0, $this->inCompany('BGT', fn () => $opportunity->history()->count()));
    }

    public function test_closed_lost_requires_a_valid_reason(): void
    {
        $opportunity = $this->opportunity();

        foreach ([[], ['lost_reason_id' => 99999]] as $input) {
            try {
                $this->move($opportunity, Stage::Lost, $input);
                $this->fail('Seharusnya ditolak.');
            } catch (PipelineRuleException $e) {
                $this->assertSame('lost_reason_id', $e->field);
            }
        }

        $reason = LostReason::query()->firstOrFail();
        $this->move($opportunity, Stage::Lost, ['lost_reason_id' => $reason->id]);

        $fresh = $this->fresh($opportunity);
        $this->assertSame(Stage::Lost, $fresh->stage);
        $this->assertSame($reason->id, $fresh->lost_reason_id);
        $this->assertNotNull($fresh->closed_at);
    }

    public function test_field_visit_requires_a_date(): void
    {
        $opportunity = $this->opportunity();

        try {
            $this->move($opportunity, Stage::VisitScheduled);
            $this->fail('Seharusnya ditolak.');
        } catch (PipelineRuleException $e) {
            $this->assertSame('next_visit_at', $e->field);
        }

        $this->move($opportunity, Stage::VisitScheduled, ['next_visit_at' => '2026-12-01 10:00']);

        $this->assertSame('2026-12-01 10:00', $this->fresh($opportunity)->next_visit_at->format('Y-m-d H:i'));
    }

    public function test_closed_won_needs_a_value_and_activates_the_customer(): void
    {
        $opportunity = $this->opportunity(['est_value_idr' => 0]);

        try {
            $this->move($opportunity, Stage::Won);
            $this->fail('Seharusnya ditolak.');
        } catch (PipelineRuleException $e) {
            $this->assertSame('est_value_idr', $e->field);
        }

        $this->move($opportunity, Stage::Won, ['est_value_idr' => 750_000_000]);

        $fresh = $this->fresh($opportunity);
        $this->assertSame(750_000_000, $fresh->est_value_idr);
        $this->assertNotNull($fresh->closed_at);
        $this->assertSame('active', $fresh->customer->status->value);
        $this->assertSame(now()->toDateString(), $fresh->customer->last_order_on->toDateString());
    }

    public function test_a_failed_move_leaves_everything_untouched(): void
    {
        $opportunity = $this->opportunity();

        try {
            $this->move($opportunity, Stage::Lost);
        } catch (PipelineRuleException) {
        }

        $this->assertSame(Stage::New, $this->fresh($opportunity)->stage);
        $this->assertSame(0, $this->inCompany('BGT', fn () => $opportunity->history()->count()));
    }

    public function test_unassigned_leads_must_be_assigned_before_progressing_but_can_be_lost(): void
    {
        $lead = $this->opportunity(['owner_id' => null]);

        $this->expectException(PipelineRuleException::class);
        $this->expectExceptionMessage('Tugaskan lead ke sales dulu');

        try {
            $this->move($lead, Stage::Contacted);
        } finally {
            $this->move($lead, Stage::Lost, ['lost_reason_id' => LostReason::query()->firstOrFail()->id]);
            $this->assertSame(Stage::Lost, $this->fresh($lead)->stage);
        }
    }

    public function test_quotation_sent_creates_one_follow_up_task(): void
    {
        $opportunity = $this->opportunity();

        $this->move($opportunity, Stage::QuotationSent);
        $this->move($opportunity, Stage::Negotiation);
        $this->move($opportunity, Stage::QuotationSent);

        $tasks = $this->inCompany('BGT', fn () => Task::query()->where('origin', 'rule:quotation_sent')->get());
        $this->assertCount(1, $tasks, 'Task follow-up tidak boleh dobel.');
        $this->assertSame($this->sales->id, $tasks[0]->assignee_id);
        $this->assertTrue($tasks[0]->due_at->isSameDay(now()->addDays(3)));
    }

    public function test_closed_opportunities_can_be_reopened(): void
    {
        $opportunity = $this->opportunity();
        $this->move($opportunity, Stage::Lost, ['lost_reason_id' => LostReason::query()->firstOrFail()->id]);

        $this->move($opportunity, Stage::Negotiation);

        $fresh = $this->fresh($opportunity);
        $this->assertSame(Stage::Negotiation, $fresh->stage);
        $this->assertNull($fresh->closed_at);
        $this->assertNull($fresh->lost_reason_id);
    }

    public function test_system_driven_stages_can_be_locked_by_config(): void
    {
        config(['crm.pipeline.system_driven_stages' => ['quotation_sent']]);

        $this->expectException(PipelineRuleException::class);

        $this->move($this->opportunity(), Stage::QuotationSent);
    }

    public function test_transition_endpoint_returns_json_errors_for_the_board(): void
    {
        $opportunity = $this->opportunity();
        $this->actingAs($this->sales);

        $this->postJson("/opportunities/{$opportunity->id}/transition", ['stage' => 'lost'])
            ->assertStatus(422)->assertJson(['field' => 'lost_reason_id'])->assertJsonPath('message', 'Pilih alasan kalah sebelum menutup sebagai Lost.');

        $this->postJson("/opportunities/{$opportunity->id}/transition", ['stage' => 'contacted'])
            ->assertOk()->assertJson(['ok' => true, 'stage' => 'contacted']);

        $this->postJson("/opportunities/{$opportunity->id}/transition", ['stage' => 'ngawur'])->assertStatus(422)->assertJsonValidationErrors('stage');
    }

    public function test_transition_form_redirects_back_with_the_error(): void
    {
        $opportunity = $this->opportunity(['est_value_idr' => 0]);

        $this->actingAs($this->sales)->from("/opportunities/{$opportunity->id}")
            ->post("/opportunities/{$opportunity->id}/transition", ['stage' => 'won'])
            ->assertRedirect("/opportunities/{$opportunity->id}")
            ->assertSessionHasErrors(['est_value_idr' => 'Isi nilai deal lebih dari nol sebelum menutup sebagai Won.']);
    }

    public function test_sales_cannot_move_opportunities_of_others_or_of_other_companies(): void
    {
        $other = $this->userWith(['BGT' => Role::Sales]);
        $theirs = $this->inCompany('BGT', fn () => Opportunity::factory()->create(['owner_id' => $other->id]));
        $foreign = $this->inCompany('BNX', fn () => Opportunity::factory()->create());

        $this->actingAs($this->sales)
            ->postJson("/opportunities/{$theirs->id}/transition", ['stage' => 'contacted'])->assertForbidden();
        $this->postJson("/opportunities/{$foreign->id}/transition", ['stage' => 'contacted'])->assertNotFound();

        $direksi = $this->userWith(['BGT' => Role::Direksi]);
        $this->actingAs($direksi)->postJson("/opportunities/{$theirs->id}/transition", ['stage' => 'contacted'])->assertForbidden();
    }

    public function test_customer_of_a_transitioned_opportunity_is_unaffected_unless_won(): void
    {
        $opportunity = $this->opportunity();
        $this->move($opportunity, Stage::Contacted);

        $this->assertSame('prospect', $this->fresh($opportunity)->customer->status->value);
        $this->assertSame(1, $this->inCompany('BGT', fn () => Customer::query()->count()));
    }
}
