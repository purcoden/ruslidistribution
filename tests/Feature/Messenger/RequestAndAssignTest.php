<?php

namespace Tests\Feature\Messenger;

use App\Modules\Customers\Models\Customer;
use App\Modules\Messenger\Models\MessengerTask;
use App\Support\Enums\Role;

class RequestAndAssignTest extends MessengerTestCase
{
    public function test_sales_request_a_multi_stop_task_and_approvers_are_notified(): void
    {
        $sales = $this->sales();
        $spv = $this->supervisor();
        $task = $this->createTask($sales);

        $this->assertSame('requested', $task->status);
        $this->assertMatchesRegularExpression('#^MSG/BGT/\d{6}/0001$#', $task->number);
        $this->assertSame(['PT Samudra Niaga', 'Bank Mandiri KCP Priok'], $task->stops->pluck('name')->all());
        $this->assertSame([1, 2], $task->stops->pluck('seq')->all());
        $this->assertSame(['photo' => true, 'receiver' => true, 'signature' => false], $task->proofRules());
        $this->assertSame($this->branchOf('BGT', 'JKT')->id, $task->branch_id);
        $this->assertSame(now()->format('Y-m-d 23:00'), $task->due_at->format('Y-m-d H:i'));
        $this->assertSame(1, $spv->notifications()->get()->where('data.type', 'messenger_request')->count());
        $this->assertSame(0, $sales->notifications()->count());

        $this->assertMatchesRegularExpression('#/0002$#', $this->createTask($sales)->number);
    }

    public function test_sales_cannot_choose_the_messenger_but_a_supervisor_can_and_the_messenger_is_notified(): void
    {
        $messenger = $this->messenger();

        $this->actingAs($this->sales())->post(route('messenger.store'), $this->payload(['assignee_id' => $messenger->id]))->assertSessionHasErrors('assignee_id');
        $this->assertSame(0, $this->inCompany('BGT', fn () => MessengerTask::query()->count()));

        $task = $this->assigned($messenger);
        $this->assertSame('assigned', $task->status);
        $this->assertSame($messenger->id, $task->assignee_id);
        $this->assertSame(1, $messenger->notifications()->get()->where('data.type', 'messenger_assigned')->count());
    }

    public function test_assignee_must_be_an_active_messenger_of_this_company(): void
    {
        $spv = $this->supervisor();
        $sales = $this->sales();
        $otherCompany = $this->messenger(['BNX']);
        $task = $this->createTask($sales);

        $this->actingAs($spv);
        foreach ([$sales->id, $otherCompany->id, $spv->id, 999999] as $bad) {
            $this->post(route('messenger.assign', $task), ['assignee_id' => $bad])->assertSessionHasErrors('assignee_id');
        }
        $this->post(route('messenger.assign', $task), [])->assertSessionHasErrors('assignee_id');
        $this->assertSame('requested', $this->inCompany('BGT', fn () => $task->fresh()->status));
    }

    public function test_assign_then_reassign_until_the_messenger_starts(): void
    {
        $a = $this->messenger();
        $b = $this->messenger();
        $task = $this->createTask($this->sales());
        $spv = $this->supervisor();

        $this->actingAs($spv)->post(route('messenger.assign', $task), ['assignee_id' => $a->id])->assertSessionHas('status');
        $this->post(route('messenger.assign', $task), ['assignee_id' => $b->id])->assertSessionHasNoErrors();
        $this->assertSame($b->id, $this->inCompany('BGT', fn () => $task->fresh()->assignee_id));

        $this->checkpoint($b, $task, 'arrive', ['stop_id' => $task->stops[0]->id])->assertOk();
        $this->actingAs($spv)->post(route('messenger.assign', $task), ['assignee_id' => $a->id])->assertSessionHasErrors();
    }

    public function test_permissions_for_request_assign_and_cancel(): void
    {
        $messenger = $this->messenger();
        $sales = $this->sales();
        $task = $this->createTask($sales);

        $this->actingAs($messenger)->get(route('messenger.create'))->assertForbidden();
        $this->actingAs($sales)->post(route('messenger.assign', $task), ['assignee_id' => $messenger->id])->assertForbidden();
        $this->actingAs($this->userWith(['BGT' => Role::Direksi]))->post(route('messenger.store'), $this->payload())->assertForbidden();

        // Peminta boleh membatalkan permintaannya sendiri selama belum berjalan; sales lain tidak.
        $this->actingAs($this->sales())->post(route('messenger.cancel', $task), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($sales)->post(route('messenger.cancel', $task), [])->assertSessionHasErrors('reason');
        $this->post(route('messenger.cancel', $task), ['reason' => 'Salah input'])->assertSessionHas('status', 'Tugas dibatalkan.');
        $this->assertSame('cancelled', $this->inCompany('BGT', fn () => $task->fresh()->status));
        $this->post(route('messenger.cancel', $task), ['reason' => 'lagi'])->assertForbidden();
    }

    public function test_validation_and_tenant_isolation(): void
    {
        $this->actingAs($this->sales());

        $this->post(route('messenger.store'), $this->payload(['title' => '']))->assertSessionHasErrors('title');
        $this->post(route('messenger.store'), $this->payload(['stops' => []]))->assertSessionHasErrors('stops');
        $this->post(route('messenger.store'), $this->payload(['stops' => array_fill(0, 9, ['name' => 'X'])]))->assertSessionHasErrors('stops');
        $this->post(route('messenger.store'), $this->payload(['kind' => 'rahasia']))->assertSessionHasErrors('kind');
        $this->post(route('messenger.store'), $this->payload(['due_date' => now()->subDay()->format('Y-m-d')]))->assertSessionHasErrors('due_date');

        $foreignCustomer = $this->inCompany('BNX', fn () => Customer::factory()->create());
        $this->post(route('messenger.store'), $this->payload(['stops' => [['name' => 'X', 'customer_id' => $foreignCustomer->id]]]))->assertSessionHasErrors('stops.0.customer_id');
        $this->assertSame(0, $this->inCompany('BGT', fn () => MessengerTask::query()->count()));
    }

    public function test_pages_render_and_copy_prefills_the_form(): void
    {
        $sales = $this->sales();
        $task = $this->createTask($sales);

        $this->actingAs($sales)->get(route('messenger.index', ['tab' => 'requested']))->assertOk()->assertSee($task->number)->assertSee('Menunggu penugasan');
        $this->get(route('messenger.show', $task))->assertOk()->assertSee('Bank Mandiri KCP Priok')->assertSee('Riwayat checkpoint');
        $this->get(route('messenger.create', ['copy' => $task->id]))->assertOk()->assertSee('Disalin dari '.$task->number);
        $this->get(route('messenger.create'))->assertOk()->assertSee('Bukti serah terima');
    }

    public function test_sales_only_see_their_own_requests_while_supervisors_see_all(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $mine = $this->createTask($a, ['title' => 'Tugas Milik A']);
        $this->createTask($b, ['title' => 'Tugas Milik B']);

        $this->actingAs($a)->get(route('messenger.index', ['tab' => 'all']))->assertSee('Tugas Milik A')->assertDontSee('Tugas Milik B');
        $this->get(route('messenger.show', $this->inCompany('BGT', fn () => MessengerTask::query()->where('title', 'Tugas Milik B')->first())))->assertForbidden();
        $this->actingAs($this->supervisor())->get(route('messenger.index', ['tab' => 'all']))->assertSee('Tugas Milik A')->assertSee('Tugas Milik B');
        $this->actingAs($this->sales('BNX'))->get(route('messenger.show', $mine))->assertNotFound();
    }
}
