<?php

namespace Tests\Feature\Campaigns;

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignRecipient;
use App\Modules\Campaigns\Models\Suppression;
use App\Modules\Campaigns\Models\WaMessage;
use App\Modules\Campaigns\Models\WaNumber;
use App\Modules\Campaigns\Support\CampaignDispatcher;
use App\Modules\Campaigns\Support\CloudApiGateway;
use App\Modules\Campaigns\Support\LogGateway;
use App\Modules\Campaigns\Support\WhatsAppException;
use App\Modules\Campaigns\Support\WhatsAppGateway;
use App\Modules\Tasks\Models\Interaction;
use App\Support\Enums\Role;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class PublicAndWhatsAppTest extends CampaignTestCase
{
    private const SECRET = 'app-secret-123';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['services.whatsapp.app_secret' => self::SECRET, 'services.whatsapp.verify_token' => 'verify-me', 'services.whatsapp.token' => 'tok']);
    }

    private function recipient(Campaign $c, string $address, string $status = 'sent', array $extra = []): CampaignRecipient
    {
        $customer = $this->customerWithContact($this->inCompany('BGT', fn () => $c->owner()->first()), 'PT '.$address);

        return $this->inCompany($c->company_id === $this->company('BNX')->id ? 'BNX' : 'BGT', fn () => CampaignRecipient::unguarded(fn () => CampaignRecipient::query()->create($extra + [
            'campaign_id' => $c->id, 'customer_id' => $customer->id, 'address' => $address, 'name' => 'PIC', 'token' => Str::random(40),
            'status' => $status, 'sent_at' => now(),
        ])));
    }

    private function reload(CampaignRecipient $r, string $company = 'BGT'): CampaignRecipient
    {
        return $this->inCompany($company, fn () => CampaignRecipient::query()->findOrFail($r->id));
    }

    // ---- Piksel dan berhenti berlangganan ----

    public function test_open_pixel_marks_read_once_and_never_downgrades(): void
    {
        $c = $this->campaignFor($this->sales());
        $r = $this->recipient($c, 'a@contoh.test');

        $this->get(route('track.open', $r->token))->assertOk()->assertHeader('Content-Type', 'image/gif')->assertHeader('Cache-Control', 'no-store, private');
        $first = $this->reload($r);
        $this->assertSame('read', $first->status->value);
        $this->assertNotNull($first->read_at);

        $this->travel(5)->minutes();
        $this->get(route('track.open', $r->token))->assertOk();
        $this->assertTrue($this->reload($r)->read_at->equalTo($first->read_at));

        $this->inCompany('BGT', fn () => $r->forceFill(['status' => 'replied'])->save());
        $this->get(route('track.open', $r->token));
        $this->assertSame('replied', $this->reload($r)->status->value);
    }

    public function test_pixel_with_a_bad_or_unknown_token_is_still_a_harmless_gif(): void
    {
        $this->get('/t/o/'.str_repeat('x', 40).'.gif')->assertOk()->assertHeader('Content-Type', 'image/gif');
        $this->get('/t/o/short.gif')->assertOk();
    }

    public function test_unsubscribe_needs_a_post_then_suppresses_and_skips_waiting_messages_everywhere_in_the_company(): void
    {
        $owner = $this->sales();
        $c1 = $this->campaignFor($owner);
        $c2 = $this->campaignFor($owner);
        $r1 = $this->recipient($c1, 'budi@contoh.test', 'sent');
        $waiting = $this->recipient($c2, 'budi@contoh.test', 'pending');
        $other = $this->recipient($c2, 'lain@contoh.test', 'pending');

        $this->get(route('unsubscribe.show', $r1->token))->assertOk()->assertSee('Berhenti berlangganan?')->assertSee('bu•')->assertDontSee('budi@contoh.test');
        $this->assertSame(0, $this->inCompany('BGT', fn () => Suppression::query()->count()));

        $this->post(route('unsubscribe.store', $r1->token))->assertOk()->assertSee('sudah berhenti berlangganan');

        $this->assertTrue($this->inCompany('BGT', fn () => Suppression::blocks('email', 'BUDI@contoh.test')));
        $this->assertSame('skipped', $this->reload($waiting)->status->value);
        $this->assertSame('pending', $this->reload($other)->status->value);

        // Mengulang aman, dan tidak memengaruhi perusahaan lain.
        $this->post(route('unsubscribe.store', $r1->token))->assertOk();
        $this->assertSame(1, $this->inCompany('BGT', fn () => Suppression::query()->count()));
        $this->assertFalse($this->inCompany('BNX', fn () => Suppression::blocks('email', 'budi@contoh.test')));
    }

    public function test_unsubscribe_works_without_a_csrf_token_for_one_click_and_rejects_bad_tokens(): void
    {
        $r = $this->recipient($this->campaignFor($this->sales()), 'oneclick@contoh.test');

        $this->post(route('unsubscribe.store', $r->token), ['List-Unsubscribe' => 'One-Click'])->assertOk();
        $this->get('/u/'.str_repeat('z', 40))->assertNotFound();
        $this->get('/u/abc')->assertNotFound();
        $this->post('/u/'.str_repeat('z', 40))->assertNotFound();
    }

    // ---- Gateway ----

    public function test_cloud_gateway_builds_the_template_request_and_returns_the_message_id(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.ABC']]], 200)]);
        $number = $this->waNumber($this->sales(), '55501');

        $id = $this->inCompany('BGT', fn () => (new CloudApiGateway)->sendTemplate($number, '6281234567890', 'penawaran_freight', 'id', ['Pak Budi', 'PT Contoh']));

        $this->assertSame('wamid.ABC', $id);
        Http::assertSent(function ($request) {
            $d = $request->data();

            return str_contains($request->url(), '/v21.0/55501/messages') && $request->hasHeader('Authorization', 'Bearer tok')
                && $d['to'] === '6281234567890' && $d['template']['name'] === 'penawaran_freight' && $d['template']['language']['code'] === 'id'
                && $d['template']['components'][0]['parameters'][1] === ['type' => 'text', 'text' => 'PT Contoh'];
        });
    }

    public function test_cloud_gateway_reports_api_errors_and_missing_token(): void
    {
        $number = $this->waNumber($this->sales(), '55502');
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Template does not exist']], 400)]);

        try {
            (new CloudApiGateway)->sendTemplate($number, '62812', 't', 'id', []);
            $this->fail('Seharusnya melempar.');
        } catch (WhatsAppException $e) {
            $this->assertStringContainsString('Template does not exist', $e->getMessage());
        }

        config(['services.whatsapp.token' => '']);
        $this->expectException(WhatsAppException::class);
        (new CloudApiGateway)->sendTemplate($number, '62812', 't', 'id', []);
    }

    public function test_gateway_binding_follows_the_driver(): void
    {
        config(['services.whatsapp.driver' => 'log']);
        $this->assertInstanceOf(LogGateway::class, app(WhatsAppGateway::class));
        config(['services.whatsapp.driver' => 'cloud']);
        $this->assertInstanceOf(CloudApiGateway::class, app(WhatsAppGateway::class));
    }

    public function test_whatsapp_campaign_runs_end_to_end_with_the_log_driver(): void
    {
        config(['services.whatsapp.driver' => 'log']);
        $sales = $this->sales();
        $number = $this->waNumber($sales);
        $this->customerWithContact($sales, 'PT Satu', [], ['whatsapp_e164' => '081234567890']);
        $c = $this->campaignFor($sales, ['channel' => 'whatsapp', 'subject_variants' => null, 'body' => null, 'wa_number_id' => $number->id, 'wa_template' => 'penawaran', 'wa_language' => 'id', 'wa_params' => ['{{nama}}']]);
        $this->actingAs($this->manager())->post(route('campaigns.schedule', $c), ['date' => now('Asia/Jakarta')->format('Y-m-d'), 'time' => now('Asia/Jakarta')->format('H:i')])->assertSessionHas('status');

        $this->assertSame(1, app(CampaignDispatcher::class)->run());

        $r = $this->recipients($c)->first();
        $this->assertSame('sent', $r->status->value);
        $this->assertStringStartsWith('log.', $r->provider_message_id);
        $this->assertSame('6281234567890', $r->address);
    }

    public function test_inactive_number_fails_the_recipient_with_a_clear_reason(): void
    {
        $sales = $this->sales();
        $number = $this->waNumber($sales);
        $this->customerWithContact($sales, 'PT Satu');
        $c = $this->campaignFor($sales, ['channel' => 'whatsapp', 'wa_number_id' => $number->id, 'wa_template' => 'penawaran', 'subject_variants' => null]);
        $this->actingAs($this->manager())->post(route('campaigns.schedule', $c), ['date' => now('Asia/Jakarta')->format('Y-m-d'), 'time' => now('Asia/Jakarta')->format('H:i')]);
        $this->inCompany('BGT', fn () => $number->forceFill(['active' => false])->save());

        app(CampaignDispatcher::class)->run();

        $r = $this->recipients($c)->first();
        $this->assertSame('failed', $r->status->value);
        $this->assertSame('Nomor WhatsApp pengirim tidak aktif.', $r->error);
    }

    // ---- Webhook ----

    private function signed(array $payload, ?string $secret = self::SECRET): TestResponse
    {
        $body = json_encode($payload);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret ?? ''),
        ], $body);
    }

    /** @return array<string, mixed> */
    private function change(string $phoneNumberId, array $value): array
    {
        return ['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => $phoneNumberId]] + $value]]]]];
    }

    public function test_webhook_verification_handshake(): void
    {
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=verify-me&hub_challenge=12345')->assertOk()->assertSee('12345');
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=salah&hub_challenge=12345')->assertForbidden();
        config(['services.whatsapp.verify_token' => '']);
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=&hub_challenge=1')->assertForbidden();
    }

    public function test_webhook_rejects_missing_wrong_signatures_and_fails_closed_without_a_secret(): void
    {
        $payload = $this->change('x', []);

        $this->postJson('/webhooks/whatsapp', $payload)->assertForbidden();
        $this->signed($payload, 'secret-lain')->assertForbidden();
        $this->signed($payload)->assertOk();

        config(['services.whatsapp.app_secret' => '']);
        $this->signed($payload, '')->assertForbidden();
    }

    public function test_status_updates_progress_forward_only_and_failures_are_recorded(): void
    {
        $sales = $this->sales();
        $this->waNumber($sales, '777');
        $c = $this->campaignFor($sales, ['channel' => 'whatsapp']);
        $r = $this->recipient($c, '6281111', 'sent', ['provider_message_id' => 'wamid.1']);
        $bad = $this->recipient($c, '6282222', 'sent', ['provider_message_id' => 'wamid.2']);

        $this->signed($this->change('777', ['statuses' => [['id' => 'wamid.1', 'status' => 'read', 'timestamp' => (string) now()->timestamp]]]))->assertOk();
        $read = $this->reload($r);
        $this->assertSame('read', $read->status->value);
        $this->assertNotNull($read->delivered_at);

        $this->signed($this->change('777', ['statuses' => [['id' => 'wamid.1', 'status' => 'delivered']]]));
        $this->assertSame('read', $this->reload($r)->status->value);

        $this->signed($this->change('777', ['statuses' => [['id' => 'wamid.2', 'status' => 'failed', 'errors' => [['title' => 'Re-engagement message']]]]]));
        $this->assertSame('failed', $this->reload($bad)->status->value);
        $this->assertSame('Re-engagement message', $this->reload($bad)->error);
    }

    public function test_incoming_reply_is_stored_matched_to_the_contact_and_marks_the_recipient_replied(): void
    {
        $sales = $this->sales();
        $this->waNumber($sales, '777');
        $c = $this->campaignFor($sales, ['channel' => 'whatsapp']);
        $customer = $this->customerWithContact($sales, 'PT Satu', [], ['whatsapp_e164' => '081234567890']);
        $r = $this->inCompany('BGT', fn () => CampaignRecipient::unguarded(fn () => CampaignRecipient::query()->create([
            'campaign_id' => $c->id, 'customer_id' => $customer->id, 'address' => '6281234567890', 'name' => 'PIC', 'token' => Str::random(40),
            'status' => 'delivered', 'sent_at' => now()->subHour(), 'provider_message_id' => 'wamid.9',
        ])));

        $payload = $this->change('777', ['messages' => [['from' => '6281234567890', 'id' => 'wamid.in1', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Boleh minta tarif ke Surabaya?']]]]);
        $this->signed($payload)->assertOk();
        $this->signed($payload)->assertOk(); // Meta bisa mengirim ulang

        $this->assertSame('replied', $this->reload($r)->status->value);
        $msg = $this->inCompany('BGT', fn () => WaMessage::query()->sole());
        $this->assertSame($customer->id, $msg->customer_id);
        $this->assertSame('Boleh minta tarif ke Surabaya?', $msg->body);
        $this->assertSame(1, $this->inCompany('BGT', fn () => Interaction::query()->where('kind', 'whatsapp')->count()));
    }

    public function test_stop_reply_suppresses_the_number_and_skips_waiting_messages(): void
    {
        $sales = $this->sales();
        $this->waNumber($sales, '777');
        $c = $this->campaignFor($sales, ['channel' => 'whatsapp']);
        $this->customerWithContact($sales, 'PT Satu', [], ['whatsapp_e164' => '081234567890']);
        $waiting = $this->recipient($c, '6281234567890', 'pending', ['sent_at' => null]);

        $this->signed($this->change('777', ['messages' => [['from' => '6281234567890', 'id' => 'wamid.stop', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => ' STOP ']]]]))->assertOk();

        $this->assertTrue($this->inCompany('BGT', fn () => Suppression::blocks('whatsapp', '6281234567890')));
        $this->assertSame('skipped', $this->reload($waiting)->status->value);
    }

    public function test_unknown_phone_number_id_and_garbage_payloads_are_ignored(): void
    {
        $this->signed($this->change('999', ['messages' => [['from' => '6281', 'id' => 'x', 'text' => ['body' => 'hi']]]]))->assertOk();
        $this->signed(['bukan' => 'meta'])->assertOk();
        $this->call('POST', '/webhooks/whatsapp', [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', 'bukan json', self::SECRET)], 'bukan json')->assertOk();
        $this->assertSame(0, WaMessage::query()->withoutGlobalScopes()->count());
    }

    public function test_events_for_one_company_number_never_touch_another_companys_recipients(): void
    {
        $bgt = $this->sales();
        $bnx = $this->sales('BNX');
        $this->waNumber($bnx, '888', 'BNX');
        $c = $this->campaignFor($bgt, ['channel' => 'whatsapp']);
        $r = $this->recipient($c, '6283333', 'sent', ['provider_message_id' => 'wamid.same']);

        $this->signed($this->change('888', ['statuses' => [['id' => 'wamid.same', 'status' => 'read']]]))->assertOk();

        $this->assertSame('sent', $this->reload($r)->status->value);
    }

    // ---- Nomor dan inbox ----

    public function test_number_management_access(): void
    {
        $sales = $this->sales();
        $mine = $this->waNumber($sales, '1');
        $theirs = $this->waNumber($this->sales(), '2');
        $form = ['label' => 'Baru', 'display_phone' => '0811-2223-3344', 'phone_number_id' => '12345', 'user_id' => $sales->id];

        $this->actingAs($sales)->get(route('wa-numbers.index'))->assertOk()->assertSee('WA '.$sales->name)->assertDontSee('WA '.$theirs->label)->assertDontSee('Tambah nomor');
        $this->actingAs($sales)->post(route('wa-numbers.store'), $form)->assertForbidden();
        $this->actingAs($sales)->patch(route('wa-numbers.toggle', $theirs))->assertForbidden();
        $this->actingAs($sales)->patch(route('wa-numbers.toggle', $mine))->assertSessionHas('status', 'Nomor dinonaktifkan.');

        $this->actingAs($this->manager())->post(route('wa-numbers.store'), $form)->assertForbidden();
        $manager = $this->userWith(['BGT' => Role::AdminGroup]);
        $this->actingAs($manager)->post(route('wa-numbers.store'), $form)->assertSessionHas('status');
        $this->assertSame('6281122233344', $this->inCompany('BGT', fn () => WaNumber::query()->where('label', 'Baru')->value('display_phone')));
        $this->actingAs($manager)->post(route('wa-numbers.store'), $form)->assertSessionHasErrors('phone_number_id');
        $this->actingAs($manager)->post(route('wa-numbers.store'), ['display_phone' => 'abc'] + $form)->assertSessionHasErrors('display_phone');
        $this->actingAs($manager)->patch(route('wa-numbers.toggle', $theirs))->assertSessionHas('status');
    }

    public function test_inbox_is_scoped_to_the_senders_number_and_handled_toggle_works(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $na = $this->waNumber($a, '1');
        $nb = $this->waNumber($b, '2');
        $make = fn ($number, $body, $id) => $this->inCompany('BGT', fn () => WaMessage::query()->create(['wa_number_id' => $number->id, 'from_e164' => '62811', 'body' => $body, 'wa_message_id' => $id, 'received_at' => now()]));
        $ma = $make($na, 'Pesan untuk A', 'm1');
        $mb = $make($nb, 'Pesan untuk B', 'm2');

        $this->actingAs($a)->get(route('wa-inbox.index'))->assertSee('Pesan untuk A')->assertDontSee('Pesan untuk B');
        $this->actingAs($this->supervisor())->get(route('wa-inbox.index'))->assertSee('Pesan untuk A')->assertSee('Pesan untuk B');

        $this->actingAs($a)->patch(route('wa-inbox.handle', $mb))->assertForbidden();
        $this->actingAs($a)->patch(route('wa-inbox.handle', $ma))->assertSessionHas('status', 'Ditandai selesai.');
        $this->actingAs($a)->get(route('wa-inbox.index', ['tab' => 'done']))->assertSee('Pesan untuk A');
        $this->actingAs($this->userWith(['BGT' => Role::Direksi]))->patch(route('wa-inbox.handle', $mb))->assertForbidden();
    }

    public function test_guests_are_redirected_from_internal_pages(): void
    {
        foreach (['campaigns.index', 'wa-numbers.index', 'wa-inbox.index'] as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }
    }
}
