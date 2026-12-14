<?php

namespace Tests\Feature\Messenger;

use App\Modules\Messenger\Models\MessengerEvent;
use App\Modules\Messenger\Models\MessengerTask;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class CheckpointTest extends MessengerTestCase
{
    private function fresh(MessengerTask $task, string $company = 'BGT'): MessengerTask
    {
        return $this->inCompany($company, fn () => MessengerTask::query()->with('stops')->findOrFail($task->id));
    }

    public function test_full_flow_arrive_finish_each_stop_then_return_completes_the_task_and_notifies_the_requester(): void
    {
        $messenger = $this->messenger();
        $sales = $this->sales();
        $task = $this->createTask($this->supervisor(), ['assignee_id' => $messenger->id]);
        $this->actingAs($sales);
        [$s1, $s2] = $task->stops;

        $this->checkpoint($messenger, $task, 'arrive', ['stop_id' => $s1->id])->assertOk()->assertJson(['ok' => true, 'status' => 'in_progress']);
        $this->checkpoint($messenger, $task, 'finish', ['stop_id' => $s1->id, 'receiver_name' => 'Bu Ratih', 'photo' => UploadedFile::fake()->image('bukti.jpg', 800, 600)])->assertOk();
        $this->checkpoint($messenger, $task, 'return')->assertStatus(422);                                   // tujuan ke-2 belum ditutup

        $this->checkpoint($messenger, $task, 'arrive', ['stop_id' => $s2->id])->assertOk();
        $this->checkpoint($messenger, $task, 'finish', ['stop_id' => $s2->id, 'receiver_name' => 'Satpam Bank'])->assertOk();
        $this->checkpoint($messenger, $task, 'return')->assertOk()->assertJson(['status' => 'completed']);

        $t = $this->fresh($task);
        $this->assertSame('completed', $t->status);
        $this->assertNotNull($t->started_at);
        $this->assertNotNull($t->returned_at);
        $this->assertSame(['done', 'done'], $t->stops->pluck('status')->all());
        $this->assertSame('Bu Ratih', $t->stops[0]->receiver_name);
        $this->assertNotNull($t->stops[0]->photo_path);
        Storage::disk('local')->assertExists($t->stops[0]->photo_path);
        $this->assertFalse($t->stops[0]->proof_incomplete);
        $this->assertTrue($t->stops[1]->proof_incomplete);                                                      // foto diminta tetapi tidak terkirim
        $this->assertSame(5, $this->inCompany('BGT', fn () => MessengerEvent::query()->count()));
        $this->assertSame(3, $this->inCompany('BGT', fn () => $task->requester()->first()->notifications()->get()->where('data.type', 'messenger_progress')->count()));
    }

    public function test_location_is_required_but_photo_is_not(): void
    {
        $messenger = $this->messenger();
        $task = $this->assigned($messenger);
        $stop = $task->stops[0];

        $this->actingAs($messenger)->post(route('messenger.checkpoint', $task->id), ['type' => 'arrive', 'uuid' => 'aaaaaaaaaaaaaaaa1', 'stop_id' => $stop->id], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('message', 'Aktifkan lokasi (GPS) dulu. Checkpoint butuh lokasi Anda.');
        $this->assertSame('pending', $this->fresh($task)->stops[0]->status);

        $this->checkpoint($messenger, $task, 'arrive', ['stop_id' => $stop->id])->assertOk();
        $this->checkpoint($messenger, $task, 'finish', ['stop_id' => $stop->id, 'receiver_name' => 'Pak Budi'])->assertOk();      // tanpa foto: tetap bisa
    }

    public function test_proof_rules_are_enforced_per_task(): void
    {
        $messenger = $this->messenger();
        $task = $this->assigned($messenger, ['proof' => ['receiver' => '1', 'signature' => '1']]);
        $stop = $task->stops[0];
        $this->checkpoint($messenger, $task, 'arrive', ['stop_id' => $stop->id])->assertOk();

        $this->checkpoint($messenger, $task, 'finish', ['stop_id' => $stop->id])->assertStatus(422);
        $this->checkpoint($messenger, $task, 'finish', ['stop_id' => $stop->id, 'receiver_name' => 'Bu Ratih'])->assertStatus(422)->assertJsonPath('message', 'Tanda tangan penerima diperlukan untuk tugas ini.');

        $png = 'data:image/png;base64,'.base64_encode((function () {
            ob_start();
            imagepng(imagecreatetruecolor(20, 10));

            return ob_get_clean();
        })());
        $this->checkpoint($messenger, $task, 'finish', ['stop_id' => $stop->id, 'receiver_name' => 'Bu Ratih', 'signature' => $png])->assertOk();
        $this->assertNotNull($this->fresh($task)->stops[0]->signature_path);

        // Semua bukti tidak dicentang: tidak ada yang wajib selain lokasi.
        $open = $this->assigned($messenger, ['proof' => []]);
        $this->checkpoint($messenger, $open, 'arrive', ['stop_id' => $open->stops[0]->id])->assertOk();
        $this->checkpoint($messenger, $open, 'finish', ['stop_id' => $open->stops[0]->id])->assertOk();
    }

    public function test_failed_stop_needs_a_reason_and_can_reschedule_into_a_new_task(): void
    {
        $messenger = $this->messenger();
        $task = $this->assigned($messenger, ['stops' => [['name' => 'PT Tutup']]]);
        $stop = $task->stops[0];

        $this->checkpoint($messenger, $task, 'fail', ['stop_id' => $stop->id])->assertStatus(422);
        $when = now()->addDay()->setTime(9, 0)->toIso8601String();
        $this->checkpoint($messenger, $task, 'fail', ['stop_id' => $stop->id, 'reason' => 'Kantor tutup', 'reschedule_at' => $when])->assertOk();

        $t = $this->fresh($task);
        $this->assertSame('failed', $t->stops[0]->status);
        $this->assertSame('Kantor tutup', $t->stops[0]->fail_reason);

        $child = $this->inCompany('BGT', fn () => MessengerTask::query()->where('parent_id', $task->id)->with('stops')->sole());
        $this->assertSame('assigned', $child->status);
        $this->assertSame($messenger->id, $child->assignee_id);
        $this->assertSame('PT Tutup', $child->stops[0]->name);
        $this->assertSame($task->number.'-R1', $child->number);
        $this->assertSame(1, $messenger->notifications()->get()->where('data.title', 'Tugas dijadwalkan ulang')->count());

        // Tugas asal tetap ditutup dengan kembali ke kantor.
        $this->checkpoint($messenger, $task, 'return')->assertOk()->assertJson(['status' => 'completed']);
    }

    public function test_events_are_idempotent_and_offline_times_are_kept(): void
    {
        $messenger = $this->messenger();
        $task = $this->assigned($messenger);
        $stop = $task->stops[0];
        $past = now()->subHours(3)->toIso8601String();
        $payload = $this->cp('arrive', ['stop_id' => $stop->id, 'occurred_at' => $past]);

        $this->actingAs($messenger);
        $this->post(route('messenger.checkpoint', $task->id), $payload, ['Accept' => 'application/json'])->assertOk()->assertJson(['duplicate' => false]);
        $this->post(route('messenger.checkpoint', $task->id), $payload, ['Accept' => 'application/json'])->assertOk()->assertJson(['duplicate' => true]);

        $this->assertSame(1, $this->inCompany('BGT', fn () => MessengerEvent::query()->count()));
        $event = $this->inCompany('BGT', fn () => MessengerEvent::query()->sole());
        $this->assertTrue($event->offline);
        $this->assertEqualsWithDelta(now()->subHours(3)->timestamp, $event->occurred_at->timestamp, 5);
        $this->assertEqualsWithDelta(now()->subHours(3)->timestamp, $this->fresh($task)->stops[0]->arrived_at->timestamp, 5);

        // Waktu perangkat ngawur (masa depan / terlalu lama) diganti waktu server.
        foreach ([now()->addDay()->toIso8601String(), now()->subDays(30)->toIso8601String(), 'bukan-tanggal'] as $i => $bad) {
            $t = $this->assigned($messenger);
            $this->checkpoint($messenger, $t, 'arrive', ['stop_id' => $t->stops[0]->id, 'occurred_at' => $bad])->assertStatus($bad === 'bukan-tanggal' ? 422 : 200);
        }
        $this->assertSame(2, $this->inCompany('BGT', fn () => MessengerEvent::query()->where('offline', false)->count()));
    }

    public function test_only_the_assignee_acts_and_closed_tasks_reject_checkpoints(): void
    {
        $messenger = $this->messenger();
        $other = $this->messenger();
        $task = $this->assigned($messenger);
        $stop = $task->stops[0];

        $this->checkpoint($other, $task, 'arrive', ['stop_id' => $stop->id])->assertNotFound();
        $this->checkpoint($this->supervisor(), $task, 'arrive', ['stop_id' => $stop->id])->assertNotFound();
        $this->checkpoint($messenger, $task, 'arrive', ['stop_id' => 999999])->assertStatus(422);
        $this->checkpoint($messenger, $task, 'finish', ['stop_id' => $stop->id])->assertStatus(422);       // belum tiba
        $this->checkpoint($messenger, $task, 'bukan-tipe')->assertStatus(422);

        $this->actingAs($this->manager())->post(route('messenger.cancel', $task), ['reason' => 'Batal'])->assertSessionHasNoErrors();
        $this->checkpoint($messenger, $task, 'arrive', ['stop_id' => $stop->id])->assertStatus(422)->assertJsonPath('message', 'Tugas ini dibatalkan.');
    }

    public function test_messenger_of_several_companies_works_tasks_from_each_regardless_of_the_active_company(): void
    {
        $messenger = $this->messenger(['BGT', 'BNX']);
        $bgt = $this->assigned($messenger, ['title' => 'Tugas dari BGT']);
        $bnx = $this->assigned($messenger, ['title' => 'Tugas dari BNX'], 'BNX');

        $this->actingAs($messenger)->get(route('messenger.my'))->assertOk()->assertSee('Tugas dari BGT')->assertSee('Tugas dari BNX')->assertSee('PT Binex Logistic');
        $this->get(route('messenger.work', $bnx->id))->assertOk()->assertSee('Tugas dari BNX')->assertSee('PT Binex Logistic');

        // Sesi aktif di BGT, tetapi checkpoint untuk tugas BNX tetap tercatat atas BNX.
        $this->checkpoint($messenger, $bnx, 'arrive', ['stop_id' => $bnx->stops[0]->id])->assertOk();
        $this->assertSame('in_progress', $this->fresh($bnx, 'BNX')->status);
        $this->assertSame('assigned', $this->fresh($bgt)->status);

        // Pengguna lain, atau anggota yang bukan penerima tugas, tidak bisa membukanya.
        $this->actingAs($this->messenger(['BNX']))->get(route('messenger.work', $bnx->id))->assertNotFound();
        $this->actingAs($this->messenger(['BGT']))->get(route('messenger.work', $bgt->id.'0'))->assertNotFound();
    }

    public function test_work_page_and_my_page_render_for_a_messenger_and_dashboard_redirects_there(): void
    {
        $messenger = $this->messenger();
        $task = $this->assigned($messenger);

        $this->actingAs($messenger)->get(route('dashboard'))->assertRedirect(route('messenger.my'));
        $this->get(route('messenger.my'))->assertOk()->assertSee($task->title)->assertSee('Berikutnya');
        $this->get(route('messenger.work', $task->id))->assertOk()->assertSee('Tiba')->assertSee('messengerWork', false)->assertSee('Gagal / tertunda');
        $this->get(route('messenger.index'))->assertOk();
    }

    public function test_proof_files_are_only_served_to_people_who_can_see_the_task(): void
    {
        $messenger = $this->messenger();
        $task = $this->assigned($messenger);
        $stop = $task->stops[0];
        $this->checkpoint($messenger, $task, 'arrive', ['stop_id' => $stop->id])->assertOk();
        $this->checkpoint($messenger, $task, 'finish', ['stop_id' => $stop->id, 'receiver_name' => 'X', 'photo' => UploadedFile::fake()->image('b.jpg', 800, 600)])->assertOk();

        $this->actingAs($messenger)->get(route('messenger.stop.photo', $stop))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->supervisor())->get(route('messenger.stop.photo', $stop))->assertOk();
        $this->actingAs($this->sales())->get(route('messenger.stop.photo', $stop))->assertForbidden();
        $this->actingAs($this->supervisor('BNX'))->get(route('messenger.stop.photo', $stop))->assertNotFound();
        $this->actingAs($this->supervisor())->get(route('messenger.stop.signature', $stop))->assertNotFound();
    }
}
