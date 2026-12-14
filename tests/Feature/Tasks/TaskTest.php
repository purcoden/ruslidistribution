<?php

namespace Tests\Feature\Tasks;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Tasks\Models\Interaction;
use App\Modules\Tasks\Models\Task;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    private function task(User $assignee, string $title, array $attributes = [], string $company = 'BGT'): Task
    {
        return $this->inCompany($company, fn () => Task::factory()->create($attributes + ['assignee_id' => $assignee->id, 'title' => $title]));
    }

    public function test_tabs_group_tasks_by_due_date_and_show_counts(): void
    {
        $sales = $this->userWith(['BGT' => Role::Sales]);
        $this->task($sales, 'Telat dua hari', ['due_at' => now()->subDays(2)]);
        $this->task($sales, 'Hari ini', ['due_at' => now()->setTime(15, 0)]);
        $this->task($sales, 'Minggu depan', ['due_at' => now()->addDays(7)]);
        $this->task($sales, 'Sudah beres', ['due_at' => now()->subDay(), 'done_at' => now()]);

        $this->actingAs($sales);
        $this->get('/tasks')->assertSee('Hari ini')->assertSee('Hari ini · 1', false)->assertSee('Terlambat · 1')->assertSee('Mendatang · 1')->assertSee('Selesai · 1')
            ->assertSee('Hari ini')->assertDontSee('Telat dua hari')->assertDontSee('Minggu depan');
        $this->get('/tasks?tab=late')->assertSee('Telat dua hari')->assertDontSee('Minggu depan');
        $this->get('/tasks?tab=soon')->assertSee('Minggu depan')->assertDontSee('Telat dua hari');
        $this->get('/tasks?tab=done')->assertSee('Sudah beres');
        $this->get('/tasks?tab=ngawur')->assertSessionHasErrors('tab');
    }

    public function test_a_task_due_later_today_is_not_late(): void
    {
        $sales = $this->userWith(['BGT' => Role::Sales]);
        $this->task($sales, 'Pagi tadi', ['due_at' => now()->startOfDay()->addHour()]);

        $this->actingAs($sales)->get('/tasks')->assertSee('Pagi tadi');
        $this->get('/tasks?tab=late')->assertDontSee('Pagi tadi');
    }

    public function test_sales_only_see_their_own_tasks_even_when_asking_for_all(): void
    {
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $dimas = $this->userWith(['BGT' => Role::Sales]);
        $this->task($ayu, 'Tugas Ayu', ['due_at' => now()]);
        $this->task($dimas, 'Tugas Dimas', ['due_at' => now()]);

        $this->actingAs($ayu)->get('/tasks?scope=all')->assertSee('Tugas Ayu')->assertDontSee('Tugas Dimas');
    }

    public function test_managers_can_switch_to_the_whole_company(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $this->task($ayu, 'Tugas Ayu', ['due_at' => now()]);
        $this->task($manager, 'Tugas Manager', ['due_at' => now()]);
        $this->task($ayu, 'Tugas Binex', ['due_at' => now()], 'BNX');

        $this->actingAs($manager)->get('/tasks')->assertSee('Tugas Manager')->assertDontSee('Tugas Ayu');
        $this->get('/tasks?scope=all')->assertSee('Tugas Manager')->assertSee('Tugas Ayu')->assertDontSee('Tugas Binex');
    }

    public function test_toggle_completes_and_reopens_a_task(): void
    {
        $sales = $this->userWith(['BGT' => Role::Sales]);
        $task = $this->task($sales, 'Telepon Budi');

        $this->actingAs($sales)->patch("/tasks/{$task->id}/toggle")->assertRedirect();
        $this->assertNotNull($this->inCompany('BGT', fn () => Task::query()->findOrFail($task->id)->done_at));

        $this->patch("/tasks/{$task->id}/toggle");
        $this->assertNull($this->inCompany('BGT', fn () => Task::query()->findOrFail($task->id)->done_at));
    }

    public function test_sales_cannot_toggle_tasks_of_others_or_of_other_companies(): void
    {
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $dimas = $this->userWith(['BGT' => Role::Sales]);
        $theirs = $this->task($dimas, 'Milik Dimas');
        $foreign = $this->task($dimas, 'Milik Binex', [], 'BNX');

        $this->actingAs($ayu)->patch("/tasks/{$theirs->id}/toggle")->assertForbidden();
        $this->patch("/tasks/{$foreign->id}/toggle")->assertNotFound();
        $this->assertNull($this->inCompany('BGT', fn () => Task::query()->findOrFail($theirs->id)->done_at));
    }

    public function test_supervisors_can_complete_tasks_of_their_team(): void
    {
        $supervisor = $this->userWith(['BGT' => Role::Supervisor]);
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $task = $this->task($ayu, 'Tim Ayu');

        $this->actingAs($supervisor)->patch("/tasks/{$task->id}/toggle")->assertRedirect();
    }

    public function test_direksi_can_read_but_not_change_tasks(): void
    {
        $direksi = $this->userWith(['BGT' => Role::Direksi]);
        $task = $this->task($direksi, 'Hanya baca');

        $this->actingAs($direksi)->get('/tasks')->assertOk()->assertDontSee('Task baru');
        $this->patch("/tasks/{$task->id}/toggle")->assertForbidden();
        $this->post('/tasks', ['title' => 'x', 'type' => 'call', 'due_date' => '2026-12-01'])->assertForbidden();
    }

    public function test_creating_a_task(): void
    {
        $sales = $this->userWith(['BGT' => Role::Sales]);
        $customer = $this->inCompany('BGT', fn () => Customer::factory()->create(['owner_id' => $sales->id]));

        $this->actingAs($sales)->post('/tasks', [
            'title' => 'Kirim jadwal kapal', 'type' => 'email', 'priority' => 'high',
            'due_date' => '2026-12-05', 'due_time' => '14:30', 'customer_id' => $customer->id,
        ])->assertRedirect();

        $task = $this->inCompany('BGT', fn () => Task::query()->firstOrFail());
        $this->assertSame('2026-12-05 14:30', $task->due_at->format('Y-m-d H:i'));
        $this->assertSame($sales->id, $task->assignee_id);
        $this->assertSame('high', $task->priority->value);
        $this->assertSame('manual', $task->origin);
        $this->assertSame($customer->id, $task->customer_id);
    }

    public function test_a_task_on_an_opportunity_inherits_its_customer(): void
    {
        $sales = $this->userWith(['BGT' => Role::Sales]);
        $opportunity = $this->inCompany('BGT', fn () => Opportunity::factory()->create(['owner_id' => $sales->id]));

        $this->actingAs($sales)->post('/tasks', ['title' => 'Follow-up', 'type' => 'call', 'due_date' => '2026-12-05', 'opportunity_id' => $opportunity->id])->assertRedirect();

        $this->assertSame($opportunity->customer_id, $this->inCompany('BGT', fn () => Task::query()->firstOrFail()->customer_id));
    }

    public function test_sales_cannot_assign_tasks_to_others_but_managers_can(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $dimas = $this->userWith(['BGT' => Role::Sales]);
        $payload = ['title' => 'Tugas', 'type' => 'call', 'due_date' => '2026-12-05'];

        $this->actingAs($ayu)->post('/tasks', $payload + ['assignee_id' => $dimas->id]);
        $this->actingAs($manager)->post('/tasks', $payload + ['assignee_id' => $dimas->id]);

        $assignees = $this->inCompany('BGT', fn () => Task::query()->orderBy('id')->pluck('assignee_id')->all());
        $this->assertSame([$ayu->id, $dimas->id], $assignees);
    }

    public function test_tasks_cannot_point_at_records_the_user_cannot_see(): void
    {
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $dimas = $this->userWith(['BGT' => Role::Sales]);
        $theirs = $this->inCompany('BGT', fn () => Customer::factory()->create(['owner_id' => $dimas->id]));
        $theirOpp = $this->inCompany('BGT', fn () => Opportunity::factory()->create(['owner_id' => $dimas->id]));
        $foreign = $this->inCompany('BNX', fn () => Customer::factory()->create());
        $payload = ['title' => 'x', 'type' => 'call', 'due_date' => '2026-12-05'];

        $this->actingAs($ayu)->post('/tasks', $payload + ['customer_id' => $theirs->id])->assertForbidden();
        $this->post('/tasks', $payload + ['opportunity_id' => $theirOpp->id])->assertForbidden();
        $this->post('/tasks', $payload + ['customer_id' => $foreign->id])->assertSessionHasErrors('customer_id');
        $this->assertSame(0, $this->inCompany('BGT', fn () => Task::query()->count()));
    }

    public function test_task_validation_messages(): void
    {
        $sales = $this->userWith(['BGT' => Role::Sales]);

        $this->actingAs($sales)->post('/tasks', ['title' => '', 'type' => 'terbang', 'due_date' => 'besok', 'due_time' => '25:99'])
            ->assertSessionHasErrors(['title' => 'Judul task wajib diisi.', 'type', 'due_date' => 'Format tanggal tidak valid.', 'due_time' => 'Format jam tidak valid.']);
    }

    public function test_task_list_links_to_customers_and_marks_automatic_tasks(): void
    {
        $sales = $this->userWith(['BGT' => Role::Sales]);
        $customer = $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Terhubung', 'owner_id' => $sales->id]));
        $this->task($sales, 'Dari aturan', ['due_at' => now(), 'customer_id' => $customer->id, 'origin' => 'rule:quotation_sent']);

        $this->actingAs($sales)->get('/tasks')->assertSee('PT Terhubung')->assertSee('Otomatis');
    }

    public function test_tasks_of_a_deleted_customer_still_render(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $customer = $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Dihapus']));
        $this->task($manager, 'Sisa task', ['due_at' => now(), 'customer_id' => $customer->id]);
        $this->actingAs($manager)->delete("/customers/{$customer->id}");

        $this->get('/tasks')->assertOk()->assertSee('Sisa task');
    }

    public function test_filters_by_sales_and_type_apply_to_list_and_counts(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $dimas = $this->userWith(['BGT' => Role::Sales]);
        $this->task($ayu, 'Telepon Ayu', ['due_at' => now(), 'type' => 'call']);
        $this->task($ayu, 'Email Ayu', ['due_at' => now(), 'type' => 'email']);
        $this->task($dimas, 'Telepon Dimas', ['due_at' => now(), 'type' => 'call']);

        $this->actingAs($manager)->get('/tasks?scope=all&sales='.$ayu->id)->assertSee('Telepon Ayu')->assertSee('Email Ayu')->assertDontSee('Telepon Dimas');
        $this->get('/tasks?scope=all&type=call')->assertSee('Telepon Ayu')->assertSee('Telepon Dimas')->assertDontSee('Email Ayu');
        $this->get('/tasks?scope=all&sales='.$dimas->id.'&type=email')->assertOk()->assertDontSee('Telepon Dimas')->assertViewHas('counts', fn ($c) => $c['today'] === 0);
        $this->get('/tasks?type=ngawur')->assertSessionHasErrors('type');

        // Sales tidak bisa melihat tugas orang lain lewat filter.
        $this->actingAs($ayu)->get('/tasks?scope=all&sales='.$dimas->id)->assertDontSee('Telepon Dimas');
    }

    public function test_selected_task_shows_customer_history_and_follow_up_creates_a_task(): void
    {
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $customer = $this->inCompany('BGT', fn () => Customer::factory()->create(['owner_id' => $sales->id, 'branch_id' => $this->branchOf('BGT', 'JKT')->id]));
        $task = $this->task($sales, 'Telepon klien', ['customer_id' => $customer->id, 'due_at' => now()]);
        $this->inCompany('BGT', fn () => (new Interaction(['customer_id' => $customer->id, 'user_id' => $sales->id, 'kind' => 'call', 'summary' => 'Bahas tarif Surabaya', 'occurred_at' => now()->subDay()]))->save());

        $this->actingAs($sales)->get('/tasks?t='.$task->id)->assertOk()->assertSee('Riwayat interaksi')->assertSee('Bahas tarif Surabaya')->assertSee('Simpan dan buat follow-up');

        $date = now()->addDays(3)->format('Y-m-d');
        $this->post(route('customers.interactions.store', $customer), ['kind' => 'whatsapp', 'summary' => 'Minta penawaran', 'follow_up_on' => $date])->assertSessionHas('status');

        $followUp = $this->inCompany('BGT', fn () => Task::query()->where('title', 'Follow-up '.$customer->name)->sole());
        $this->assertSame('whatsapp', $followUp->type->value);
        $this->assertSame($date, $followUp->due_at->format('Y-m-d'));
        $this->assertSame($sales->id, $followUp->assignee_id);

        $this->post(route('customers.interactions.store', $customer), ['kind' => 'call', 'summary' => 'x', 'follow_up_on' => now()->subDay()->format('Y-m-d')])->assertSessionHasErrors('follow_up_on');
        $this->post(route('customers.interactions.store', $customer), ['kind' => 'call', 'summary' => 'tanpa follow-up'])->assertSessionHas('status', 'Interaksi dicatat.');
        $this->assertSame(1, $this->inCompany('BGT', fn () => Task::query()->where('title', 'like', 'Follow-up%')->count()));
    }

    public function test_task_detail_of_someone_elses_task_is_not_shown_to_sales(): void
    {
        $ayu = $this->userWith(['BGT' => Role::Sales]);
        $dimas = $this->userWith(['BGT' => Role::Sales]);
        $theirs = $this->task($dimas, 'Rahasia Dimas', ['due_at' => now()]);

        $this->actingAs($ayu)->get('/tasks?t='.$theirs->id)->assertOk()->assertDontSee('Rahasia Dimas');
    }

    public function test_header_summarises_the_day_and_tasks_have_quick_contact_actions(): void
    {
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $customer = $this->inCompany('BGT', function () use ($sales) {
            $c = Customer::factory()->create(['owner_id' => $sales->id, 'branch_id' => $this->branchOf('BGT', 'JKT')->id]);
            Contact::factory()->create(['customer_id' => $c->id, 'is_primary' => true, 'phone_e164' => '62215550123', 'whatsapp_e164' => '628123456789']);

            return $c;
        });
        $this->task($sales, 'Hubungi klien', ['customer_id' => $customer->id, 'due_at' => now()]);
        $this->task($sales, 'Terlambat', ['due_at' => now()->subDays(2)]);

        $this->actingAs($sales)->get('/tasks')->assertOk()->assertSee('1 task hari ini')->assertSee('1 terlambat')
            ->assertSee('tel:+62215550123', false)->assertSee('https://wa.me/628123456789', false)->assertSee('Customer');
    }

    public function test_automation_panel_counts_rule_generated_tasks_of_the_last_30_days(): void
    {
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $this->task($sales, 'Auto 1', ['origin' => 'rule:visit_done', 'due_at' => now()]);
        $this->task($sales, 'Auto 2', ['origin' => 'rule:visit_done', 'due_at' => now()]);
        $this->task($sales, 'Manual', ['origin' => 'manual', 'due_at' => now()]);
        $old = $this->task($sales, 'Auto lama', ['origin' => 'rule:visit_done', 'due_at' => now()]);
        $this->inCompany('BGT', fn () => $old->forceFill(['created_at' => now()->subDays(40)])->save());

        $response = $this->actingAs($sales)->get('/tasks')->assertOk()->assertSee('Pengingat otomatis')->assertSee('Kunjungan selesai');
        $this->assertSame(2, collect($response->viewData('automations'))->firstWhere('title', 'Kunjungan selesai')['count']);
    }
}
