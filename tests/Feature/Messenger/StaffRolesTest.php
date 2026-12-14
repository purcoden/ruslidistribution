<?php

namespace Tests\Feature\Messenger;

use App\Modules\Messenger\Models\MessengerTask;
use Spatie\Permission\Models\Role;

class StaffRolesTest extends MessengerTestCase
{
    public function test_finance_accounting_hrd_ga_and_leader_can_assign_a_task_straight_to_a_messenger_and_it_lands_in_the_pwa_list(): void
    {
        foreach (['custom_finance', 'custom_akunting', 'custom_hrd', 'custom_ga', 'custom_leader_messenger'] as $role) {
            $messenger = $this->messenger();
            $staff = $this->staff($role);

            $task = $this->createTask($staff, ['title' => 'Tugas dari '.$role, 'assignee_id' => $messenger->id]);

            $this->assertSame('assigned', $task->status, $role);
            $this->assertSame($messenger->id, $task->assignee_id);
            $this->assertSame($staff->id, $task->requested_by);

            // Muncul di daftar "Tugas saya" (halaman utama PWA messenger) dan bisa dibuka.
            $this->actingAs($messenger)->get(route('messenger.my'))->assertOk()->assertSee('Tugas dari '.$role);
            $this->get(route('messenger.work', $task->id))->assertOk()->assertSee('Tugas dari '.$role);
            $this->assertSame(1, $messenger->notifications()->get()->where('data.type', 'messenger_assigned')->count());
        }
    }

    public function test_leader_sees_all_tasks_assigns_reassigns_cancels_and_reads_reports_but_does_not_appear_as_a_messenger(): void
    {
        $leader = $this->staff('custom_leader_messenger');
        $a = $this->messenger();
        $b = $this->messenger();
        $task = $this->createTask($this->sales(), ['title' => 'Permintaan sales']);

        $this->actingAs($leader)->get(route('messenger.index', ['tab' => 'requested']))->assertOk()->assertSee('Permintaan sales');
        $this->post(route('messenger.assign', $task), ['assignee_id' => $a->id])->assertSessionHasNoErrors();
        $this->post(route('messenger.assign', $task), ['assignee_id' => $b->id])->assertSessionHasNoErrors();
        $this->assertSame($b->id, $this->inCompany('BGT', fn () => $task->fresh()->assignee_id));

        $this->get(route('messenger.report'))->assertOk();
        $this->post(route('messenger.cancel', $task), ['reason' => 'Dibatalkan leader'])->assertSessionHas('status');
    }

    public function test_leader_can_set_a_task_for_himself_and_work_it_in_the_pwa_while_other_staff_cannot(): void
    {
        $leader = $this->staff('custom_leader_messenger');
        $finance = $this->staff('custom_finance');
        $manager = $this->manager();

        $task = $this->createTask($leader, ['title' => 'Antar sendiri', 'assignee_id' => $leader->id]);

        $this->assertSame('assigned', $task->status);
        $this->assertSame($leader->id, $task->assignee_id);
        $this->actingAs($leader)->get(route('messenger.my'))->assertOk()->assertSee('Antar sendiri');
        $this->get(route('messenger.work', $task->id))->assertOk();
        $this->checkpoint($leader, $task, 'arrive', ['stop_id' => $task->stops[0]->id])->assertOk();
        $this->checkpoint($leader, $task, 'finish', ['stop_id' => $task->stops[0]->id, 'receiver_name' => 'Bu Ratih'])->assertOk();

        // Leader juga bisa menugaskan dirinya pada permintaan orang lain.
        $other = $this->createTask($this->sales(), ['title' => 'Permintaan sales']);
        $this->actingAs($leader)->post(route('messenger.assign', $other), ['assignee_id' => $leader->id])->assertSessionHasNoErrors();
        $this->assertSame($leader->id, $this->inCompany('BGT', fn () => $other->fresh()->assignee_id));

        // Finance, manager, dan supervisor tidak bisa menjadikan dirinya messenger.
        $third = $this->createTask($this->sales(), ['title' => 'Lainnya']);
        foreach ([$finance, $manager, $this->supervisor()] as $person) {
            $this->actingAs($leader)->post(route('messenger.assign', $third), ['assignee_id' => $person->id])->assertSessionHasErrors('assignee_id');
        }
    }

    public function test_requesters_without_assign_rights_still_create_requests_for_the_leader_to_assign(): void
    {
        $leader = $this->staff('custom_leader_messenger');
        $sales = $this->sales();

        $this->createTask($sales);

        $this->assertSame(1, $leader->notifications()->get()->where('data.type', 'messenger_request')->count());
    }

    public function test_staff_roles_only_get_the_messenger_menu_and_nothing_else(): void
    {
        $finance = $this->staff('custom_finance');

        $this->actingAs($finance)->get(route('messenger.index'))->assertOk();
        $this->get(route('messenger.create'))->assertOk()->assertSee('Messenger');
        $this->get(route('customers.index'))->assertForbidden();
        $this->get(route('quotations.index'))->assertForbidden();
        $this->get(route('users.index'))->assertForbidden();
        $this->assertSame(0, $this->inCompany('BGT', fn () => MessengerTask::query()->count()));
    }

    public function test_default_roles_exist_in_every_company(): void
    {
        foreach (['BGT', 'BNX', 'TTL'] as $code) {
            foreach (['custom_messenger', 'custom_leader_messenger', 'custom_akunting', 'custom_finance', 'custom_hrd', 'custom_ga'] as $role) {
                $this->assertTrue(Role::query()->where('company_id', $this->company($code)->id)->where('name', $role)->where('is_custom', true)->exists(), "$code $role");
            }
        }
    }
}
