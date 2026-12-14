<?php

namespace Tests\Feature\Campaigns;

use App\Models\User;
use App\Modules\Campaigns\Models\Suppression;
use App\Modules\Campaigns\Models\WaMessage;
use App\Modules\Campaigns\Models\WaNumber;
use App\Modules\Campaigns\Support\WhatsAppGateway;
use App\Modules\Quotations\Models\RateInquiry;
use App\Modules\Tasks\Models\Interaction;
use App\Support\Enums\Role;
use Illuminate\Support\Facades\Http;

class WaReplyTest extends CampaignTestCase
{
    /** @var array<int, WaNumber> */
    private array $numbers = [];

    private function inbound(User $user, ?int $customerId = null, $at = null, string $from = '628111'): WaMessage
    {
        $number = $this->numbers[$user->id] ??= $this->waNumber($user, 'pn-'.$user->id);

        return $this->inCompany('BGT', fn () => WaMessage::query()->create([
            'wa_number_id' => $number->id, 'customer_id' => $customerId, 'from_e164' => $from, 'body' => 'Mau tanya tarif FCL Jakarta-Surabaya',
            'wa_message_id' => 'in-'.uniqid(), 'received_at' => $at ?? now(),
        ]));
    }

    private function sentTexts(): array
    {
        return Http::recorded()->map(fn ($pair) => $pair[0]->data())->all();
    }

    public function test_conversation_shows_the_thread_and_the_reply_box_inside_the_24h_window(): void
    {
        $sales = $this->sales();
        $m = $this->inbound($sales);

        $this->actingAs($sales)->get(route('wa-inbox.index', ['m' => $m->id]))->assertOk()
            ->assertSee('Mau tanya tarif FCL')->assertSee('Kirim balasan')->assertSee('Riwayat pesan');
    }

    public function test_reply_is_sent_stored_marks_the_message_handled_and_logs_an_interaction(): void
    {
        config(['services.whatsapp.driver' => 'cloud', 'services.whatsapp.token' => 'tok']);
        app()->forgetInstance(WhatsAppGateway::class);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OUT1']]], 200)]);
        $sales = $this->sales();
        $customer = $this->customerWithContact($sales, 'PT Balas', [], ['whatsapp_e164' => '628111']);
        $m = $this->inbound($sales, $customer->id);

        $this->actingAs($sales)->post(route('wa-inbox.reply', $m), ['body' => 'Baik, kami kirim tarifnya sore ini.'])->assertSessionHas('status', 'Balasan terkirim.');

        $payload = $this->sentTexts()[0];
        $this->assertSame('text', $payload['type']);
        $this->assertSame('628111', $payload['to']);
        $this->assertSame('Baik, kami kirim tarifnya sore ini.', $payload['text']['body']);

        $out = $this->inCompany('BGT', fn () => WaMessage::query()->where('direction', 'out')->sole());
        $this->assertSame('wamid.OUT1', $out->wa_message_id);
        $this->assertSame($sales->id, $out->sent_by);
        $this->assertNotNull($this->inCompany('BGT', fn () => $m->fresh()->handled_at));
        $this->assertSame(1, $this->inCompany('BGT', fn () => Interaction::query()->where('direction', 'out')->where('customer_id', $customer->id)->count()));

        // Balasan keluar tidak muncul sebagai pesan masuk di daftar.
        $this->get(route('wa-inbox.index', ['tab' => 'done']))->assertSee('Mau tanya tarif FCL')->assertDontSee('Baik, kami kirim tarifnya sore ini.', false);
        $this->get(route('wa-inbox.index', ['tab' => 'done', 'm' => $m->id]))->assertSee('Baik, kami kirim tarifnya sore ini.');
    }

    public function test_reply_is_refused_after_24_hours_or_for_stopped_numbers_and_never_calls_the_api(): void
    {
        config(['services.whatsapp.driver' => 'cloud', 'services.whatsapp.token' => 'tok']);
        app()->forgetInstance(WhatsAppGateway::class);
        Http::fake();
        $sales = $this->sales();
        $old = $this->inbound($sales, null, now()->subHours(25), '628222');
        $fresh = $this->inbound($sales, null, null, '628333');
        $this->inCompany('BGT', fn () => Suppression::add('whatsapp', '628333', 'stop'));

        $this->actingAs($sales)->post(route('wa-inbox.reply', $old), ['body' => 'Halo'])->assertSessionHasErrors('body');
        $this->post(route('wa-inbox.reply', $fresh), ['body' => 'Halo'])->assertSessionHasErrors('body');
        $this->post(route('wa-inbox.reply', $fresh), ['body' => ''])->assertSessionHasErrors('body');
        $this->get(route('wa-inbox.index', ['m' => $old->id]))->assertSee('Jendela balasan 24 jam sudah lewat')->assertDontSee('Kirim balasan');

        Http::assertNothingSent();
        $this->assertSame(0, $this->inCompany('BGT', fn () => WaMessage::query()->where('direction', 'out')->count()));
    }

    public function test_gateway_errors_are_shown_and_nothing_is_stored(): void
    {
        config(['services.whatsapp.driver' => 'cloud', 'services.whatsapp.token' => 'tok']);
        app()->forgetInstance(WhatsAppGateway::class);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Re-engagement message']], 400)]);
        $sales = $this->sales();
        $m = $this->inbound($sales);

        $this->actingAs($sales)->post(route('wa-inbox.reply', $m), ['body' => 'Halo'])->assertSessionHasErrors('body');

        $this->assertSame(0, $this->inCompany('BGT', fn () => WaMessage::query()->where('direction', 'out')->count()));
        $this->assertNull($this->inCompany('BGT', fn () => $m->fresh()->handled_at));
    }

    public function test_reply_and_conversation_follow_number_ownership(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $m = $this->inbound($a);

        $this->actingAs($b)->post(route('wa-inbox.reply', $m), ['body' => 'x'])->assertForbidden();
        $this->actingAs($b)->get(route('wa-inbox.index', ['m' => $m->id]))->assertForbidden();
        $this->actingAs($this->sales('BNX'))->post(route('wa-inbox.reply', $m), ['body' => 'x'])->assertNotFound();
        $this->actingAs($this->userWith(['BGT' => Role::Direksi]))->post(route('wa-inbox.reply', $m), ['body' => 'x'])->assertForbidden();
    }

    public function test_note_a_whatsapp_message_as_a_rate_inquiry(): void
    {
        $sales = $this->sales();
        $customer = $this->customerWithContact($sales, 'PT Tanya Harga', [], ['whatsapp_e164' => '628111']);
        $m = $this->inbound($sales, $customer->id);

        $this->actingAs($sales)->get(route('rate-inquiries.create', ['wa_message' => $m->id]))->assertOk()
            ->assertSee('Dicatat dari balasan WhatsApp')->assertSee('Mau tanya tarif FCL')->assertSee('name="wa_message"', false);

        $this->post(route('rate-inquiries.store'), [
            'wa_message' => $m->id, 'customer_id' => $customer->id, 'service_type' => 'ocean_fcl', 'origin' => 'Jakarta', 'destination' => 'Surabaya', 'cargo' => 'Mesin', 'notes' => 'Dari WhatsApp',
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, $this->inCompany('BGT', fn () => RateInquiry::query()->count()));
        $this->assertNotNull($this->inCompany('BGT', fn () => $m->fresh()->handled_at));
    }

    public function test_wa_prefill_ignores_messages_the_user_cannot_see(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $m = $this->inbound($a);

        $this->actingAs($b)->get(route('rate-inquiries.create', ['wa_message' => $m->id]))->assertOk()->assertDontSee('Mau tanya tarif FCL');
    }

    public function test_conversation_shows_quotation_shortcut_and_the_open_rate_inquiry_with_remaining_sla(): void
    {
        $sales = $this->sales();
        $customer = $this->customerWithContact($sales, 'PT Chat Tarif', [], ['whatsapp_e164' => '628111']);
        $m = $this->inbound($sales, $customer->id);
        $this->inCompany('BGT', function () use ($sales, $customer): void {
            $i = new RateInquiry(['customer_id' => $customer->id, 'requested_by' => $sales->id, 'service_type' => 'ocean_fcl', 'origin' => 'Jakarta', 'destination' => 'Surabaya', 'cargo' => 'X']);
            $i->forceFill(['branch_id' => $customer->branch_id, 'created_at' => now()->subMinutes(35)])->save();
        });
        config(['crm.rate_inquiry.sla_hours' => 4]);

        $this->actingAs($sales)->get(route('wa-inbox.index', ['m' => $m->id]))->assertOk()
            ->assertSee('Buat quotation')->assertSee('customer_id='.$customer->id, false)->assertSee('Rate inquiry Jakarta → Surabaya')->assertSee('sisa 3 j 25 m');

        // Sales lain tidak melihat permintaan harga milik orang lain.
        $other = $this->sales();
        $m2 = $this->inCompany('BGT', fn () => WaMessage::query()->create(['wa_number_id' => $this->waNumber($other, 'pn-other')->id, 'customer_id' => $customer->id, 'from_e164' => '628999', 'body' => 'Halo', 'wa_message_id' => 'in-x', 'received_at' => now()]));
        $this->actingAs($other)->get(route('wa-inbox.index', ['m' => $m2->id]))->assertOk()->assertDontSee('Rate inquiry Jakarta');
    }
}
