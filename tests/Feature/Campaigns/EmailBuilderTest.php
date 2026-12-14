<?php

namespace Tests\Feature\Campaigns;

use App\Models\User;
use App\Modules\Campaigns\Mail\CampaignMail;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignClick;
use App\Modules\Campaigns\Models\CampaignRecipient;
use App\Modules\Campaigns\Models\CampaignTemplate;
use App\Modules\Campaigns\Support\CampaignDispatcher;
use App\Modules\Campaigns\Support\EmailBlocks;
use App\Modules\Campaigns\Support\EmailContent;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class EmailBuilderTest extends CampaignTestCase
{
    /** @return list<array<string, string>> */
    private function blocks(): array
    {
        return [
            ['type' => 'heading', 'title' => 'Tarif untuk {{perusahaan}}', 'text' => 'Halo {{nama}}'],
            ['type' => 'text', 'text' => "Kami **siap** membantu.\n\n[Lihat tarif](https://contoh.test/tarif)"],
            ['type' => 'table', 'title' => 'Rute', 'text' => 'Jakarta - Surabaya | 20ft | Rp 4.500.000'],
            ['type' => 'callout', 'text' => 'Berlaku sampai akhir bulan'],
            ['type' => 'image', 'url' => 'https://contoh.test/banner.png', 'alt' => 'Banner'],
            ['type' => 'button', 'label' => 'Minta penawaran', 'url' => 'https://contoh.test/minta'],
            ['type' => 'divider'],
        ];
    }

    private function emailPayload(array $override = []): array
    {
        return $this->payload(['body' => null, 'preheader' => 'Tarif terbaru untuk Anda', 'blocks' => $this->blocks()] + $override);
    }

    private function scheduled(User $owner, array $attributes = []): Campaign
    {
        $this->customerWithContact($owner, 'PT Uji Klik');
        $c = $this->campaignFor($owner, $attributes + ['subject_variants' => ['Subjek {{nama}}'], 'preheader' => 'Pratinjau {{company}}', 'blocks' => $this->blocks()]);
        $this->actingAs($this->manager())->post(route('campaigns.schedule', $c), ['date' => now('Asia/Jakarta')->format('Y-m-d'), 'time' => now('Asia/Jakarta')->format('H:i')])->assertSessionHas('status');

        return $this->fresh($c);
    }

    // ---- Penyimpanan ----

    public function test_blocks_and_preheader_are_saved_and_cleaned(): void
    {
        $sales = $this->sales();
        $payload = $this->emailPayload();
        $payload['blocks'][] = ['type' => 'script', 'text' => 'dibuang'];
        $payload['blocks'][1]['extra'] = 'dibuang';

        $this->actingAs($sales)->post(route('campaigns.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();

        $c = $this->inCompany('BGT', fn () => Campaign::query()->sole());
        $this->assertSame('Tarif terbaru untuk Anda', $c->preheader);
        $this->assertCount(7, $c->blocks);
        $this->assertSame(['heading', 'text', 'table', 'callout', 'image', 'button', 'divider'], array_column($c->blocks, 'type'));
        $this->assertArrayNotHasKey('extra', $c->blocks[1]);
        $this->assertNull($c->body);
    }

    public function test_links_must_be_https_and_buttons_need_label_and_url(): void
    {
        $sales = $this->sales();
        $this->actingAs($sales);

        $bad = $this->emailPayload();
        $bad['blocks'][5]['url'] = 'javascript:alert(1)';
        $this->post(route('campaigns.store'), $bad)->assertSessionHasErrors('blocks');

        $http = $this->emailPayload();
        $http['blocks'][4]['url'] = 'http://contoh.test/x.png';
        $this->post(route('campaigns.store'), $http)->assertSessionHasErrors('blocks');

        $empty = $this->emailPayload();
        $empty['blocks'][5]['label'] = '';
        $this->post(route('campaigns.store'), $empty)->assertSessionHasErrors('blocks');

        $this->assertSame(0, $this->inCompany('BGT', fn () => Campaign::query()->count()));
    }

    public function test_email_needs_blocks_or_a_body_and_legacy_body_still_works(): void
    {
        $sales = $this->sales();
        $this->actingAs($sales);

        $this->post(route('campaigns.store'), $this->payload(['body' => null]))->assertSessionHasErrors('body');
        $this->post(route('campaigns.store'), $this->payload())->assertSessionHasNoErrors();
        $this->post(route('campaigns.store'), $this->payload(['name' => 'B', 'body' => null, 'blocks' => array_fill(0, 31, ['type' => 'divider'])]))->assertSessionHasErrors('blocks');
    }

    public function test_edit_form_opens_the_builder_with_saved_blocks_and_legacy_body_becomes_a_text_block(): void
    {
        $sales = $this->sales();
        $with = $this->campaignFor($sales, ['blocks' => $this->blocks(), 'preheader' => 'Teks pratinjau uji']);
        $legacy = $this->campaignFor($sales, ['body' => 'Isi lama campaign']);

        $this->actingAs($sales)->get(route('campaigns.edit', $with))->assertOk()
            ->assertSee('Blok konten')->assertSee('Teks pratinjau uji')->assertSee('Minta penawaran', false)->assertSee('Pratinjau');
        $this->get(route('campaigns.edit', $legacy))->assertOk()->assertSee('Isi lama campaign', false);
    }

    public function test_presets_and_saved_templates_prefill_a_new_campaign(): void
    {
        $sales = $this->sales();

        $this->actingAs($sales)->get(route('campaigns.create', ['template' => 'preset:tarif']))->assertOk()->assertSee('Tarif freight terbaru', false);
        $this->get(route('campaigns.create', ['template' => 'preset:tidak-ada']))->assertOk()->assertDontSee('Tarif freight terbaru', false);

        $c = $this->campaignFor($sales, ['blocks' => $this->blocks(), 'subject_variants' => ['S']]);
        $this->post(route('campaigns.template.store', $c), ['name' => 'Tarif standar'])->assertSessionHas('status');
        $t = $this->inCompany('BGT', fn () => CampaignTemplate::query()->sole());

        $this->get(route('campaigns.create', ['template' => $t->id]))->assertOk()->assertSee('Minta penawaran', false)->assertSee('Tarif standar');
    }

    public function test_templates_are_per_company_and_only_deletable_by_their_creator(): void
    {
        $sales = $this->sales();
        $c = $this->campaignFor($sales, ['blocks' => $this->blocks()]);
        $this->actingAs($sales)->post(route('campaigns.template.store', $c), ['name' => 'Milik A']);
        $t = $this->inCompany('BGT', fn () => CampaignTemplate::query()->sole());

        $this->get(route('campaigns.index'));                                 // flash status dibuang dulu
        $this->actingAs($this->sales('BNX'))->get(route('campaigns.create'))->assertDontSee('Milik A');
        $this->actingAs($this->sales('BNX'))->delete(route('campaigns.template.destroy', $t))->assertNotFound();
        $this->actingAs($this->sales())->delete(route('campaigns.template.destroy', $t))->assertForbidden();
        $this->actingAs($sales)->delete(route('campaigns.template.destroy', $t))->assertSessionHas('status', 'Template dihapus.');
        $this->assertSame(0, $this->inCompany('BGT', fn () => CampaignTemplate::query()->count()));

        $legacy = $this->campaignFor($sales, ['body' => 'teks']);
        $this->actingAs($sales)->post(route('campaigns.template.store', $legacy), ['name' => 'X'])->assertSessionHasErrors('name');
        $this->actingAs($this->sales())->post(route('campaigns.template.store', $c), ['name' => 'X'])->assertForbidden();
    }

    // ---- Render ----

    public function test_renderer_escapes_everything_and_personalises(): void
    {
        $html = app(EmailBlocks::class)->render([
            ['type' => 'heading', 'title' => '<script>x</script> {{nama}}', 'text' => ''],
            ['type' => 'text', 'text' => "<img src=x onerror=alert(1)>\n\n[Jahat](javascript:alert(1))"],
            ['type' => 'button', 'label' => '"><b>', 'url' => 'https://contoh.test/a?x=1&y=2'],
            ['type' => 'table', 'title' => '', 'text' => '<i>a</i> | b'],
            ['type' => 'image', 'url' => 'https://contoh.test/i.png', 'alt' => '"x"', 'link' => 'https://contoh.test/l'],
        ], ['nama' => 'Budi', 'perusahaan' => 'PT A', 'sales' => 'S', 'company' => 'C']);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('&lt;script&gt;x&lt;/script&gt; Budi', $html);
        $this->assertStringContainsString('href="https://contoh.test/a?x=1&amp;y=2"', $html);
        $this->assertStringContainsString('&lt;i&gt;a&lt;/i&gt;', $html);
        $this->assertStringContainsString('alt="&quot;x&quot;"', $html);
    }

    public function test_incomplete_buttons_and_images_render_nothing(): void
    {
        $html = app(EmailBlocks::class)->render([['type' => 'button', 'label' => 'x'], ['type' => 'image', 'alt' => 'a'], ['type' => 'tidak-dikenal']], []);

        $this->assertSame('', $html);
    }

    // ---- Pratinjau ----

    public function test_draft_preview_renders_unsaved_blocks_with_its_own_security_headers(): void
    {
        config(['crm.security.csp' => true]);
        $sales = $this->sales();

        $response = $this->actingAs($sales)->post(route('campaigns.preview'), ['preheader' => 'Pratinjau uji', 'subject_variants' => 'Subjek {{nama}}', 'blocks' => $this->blocks()])->assertOk();

        $response->assertSee('Tarif untuk PT Contoh Niaga', false)->assertSee('Halo Ibu Ratih Kusuma', false)->assertSee('Subjek: ', false)->assertSee('Subjek Ibu Ratih Kusuma', false)
            ->assertSee('Pratinjau uji', false)->assertSee('Minta penawaran', false);
        $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
        $this->assertStringContainsString("img-src 'self' https: data:", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("default-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('/t/c/', $response->getContent());      // pratinjau tidak melacak
    }

    public function test_preview_needs_permission_and_saved_preview_follows_campaign_access(): void
    {
        $owner = $this->sales();
        $c = $this->campaignFor($owner, ['blocks' => $this->blocks(), 'subject_variants' => ['S']]);

        $this->actingAs($owner)->get(route('campaigns.preview.saved', $c))->assertOk()->assertSee('Banner', false);
        $this->actingAs($this->sales())->get(route('campaigns.preview.saved', $c))->assertForbidden();
        $this->actingAs($this->sales('BNX'))->get(route('campaigns.preview.saved', $c))->assertNotFound();
        $this->post(route('campaigns.preview'), ['blocks' => []])->assertOk();
        auth()->logout();
        $this->post(route('campaigns.preview'), [])->assertRedirect();
    }

    public function test_default_pages_still_deny_framing(): void
    {
        $this->actingAs($this->sales())->get(route('campaigns.index'))->assertHeader('X-Frame-Options', 'DENY');
    }

    // ---- Pengiriman & klik ----

    public function test_email_is_sent_with_preheader_and_signed_click_links_only_for_blocks(): void
    {
        Mail::fake();
        config(['crm.campaign.daily_cap' => ['email' => 500, 'whatsapp' => 100], 'crm.campaign.batch_per_minute' => 30]);
        $sales = $this->sales();
        $c = $this->scheduled($sales);

        app(CampaignDispatcher::class)->run();

        Mail::assertSent(CampaignMail::class, function (CampaignMail $m) {
            $html = $m->render();

            return $m->preheader === 'Pratinjau PT Bina Global Transport'
                && str_contains($html, 'Pratinjau PT Bina Global Transport')
                && substr_count($html, '/t/c/') === 2                                  // tautan teks + tombol; gambar tanpa tautan
                && str_contains($html, 'signature=')
                && str_contains($html, '/u/')                                         // berhenti berlangganan tidak dibungkus
                && ! str_contains($html, 'href="https://contoh.test/minta"');
        });
        $this->assertNotNull($c);
    }

    public function test_click_is_recorded_and_redirects_to_the_original_https_url(): void
    {
        Mail::fake();
        config(['crm.campaign.daily_cap' => ['email' => 500, 'whatsapp' => 100], 'crm.campaign.batch_per_minute' => 30]);
        $c = $this->scheduled($this->sales());
        app(CampaignDispatcher::class)->run();
        $r = $this->inCompany('BGT', fn () => $c->recipients()->sole());

        $url = EmailContent::trackedUrl($r->token, 'https://contoh.test/minta');
        $this->get($url)->assertRedirect('https://contoh.test/minta');
        $this->get($url)->assertRedirect('https://contoh.test/minta');

        $r = $this->inCompany('BGT', fn () => $r->fresh());
        $this->assertNotNull($r->clicked_at);
        $this->assertSame('read', $r->status->value);
        $this->assertSame(2, $this->inCompany('BGT', fn () => CampaignClick::query()->where('url', 'https://contoh.test/minta')->count()));
    }

    public function test_tampered_or_unsigned_click_links_are_rejected(): void
    {
        $token = str_repeat('a', 40);
        $signed = EmailContent::trackedUrl($token, 'https://contoh.test/ok');

        $this->get($signed.'x')->assertNotFound();
        $this->get('/t/c/'.$token.'?u='.rtrim(strtr(base64_encode('https://jahat.test'), '+/', '-_'), '='))->assertNotFound();
        $this->get(str_replace(rtrim(strtr(base64_encode('https://contoh.test/ok'), '+/', '-_'), '='), rtrim(strtr(base64_encode('https://jahat.test'), '+/', '-_'), '='), $signed))->assertNotFound();

        // Tanda tangan sah tetapi skema bukan https: tetap ditolak.
        $js = URL::signedRoute('track.click', ['token' => $token, 'u' => rtrim(strtr(base64_encode('javascript:alert(1)'), '+/', '-_'), '=')]);
        $this->get($js)->assertNotFound();

        // Token tak dikenal: tetap diarahkan (tanda tangan sah), tanpa mencatat apa pun.
        $this->get($signed)->assertRedirect('https://contoh.test/ok');
        $this->assertSame(0, $this->inCompany('BGT', fn () => CampaignClick::query()->count()));
    }

    public function test_test_send_uses_blocks_without_tracking_links(): void
    {
        Mail::fake();
        $sales = $this->sales();
        $c = $this->campaignFor($sales, ['blocks' => $this->blocks(), 'body' => null, 'preheader' => 'Tes pratinjau']);

        $this->actingAs($sales)->post(route('campaigns.test', $c))->assertSessionHas('status');

        Mail::assertSent(CampaignMail::class, fn (CampaignMail $m) => str_contains($m->render(), 'Minta penawaran') && ! str_contains($m->render(), '/t/c/') && $m->preheader === 'Tes pratinjau');
    }

    // ---- Halaman detail ----

    public function test_show_page_lists_checks_preview_and_click_stats(): void
    {
        $sales = $this->sales();
        $c = $this->campaignFor($sales, ['blocks' => $this->blocks(), 'subject_variants' => ['Subjek {{nama}}'], 'preheader' => null, 'body' => null]);

        $this->actingAs($sales)->get(route('campaigns.show', $c))->assertOk()
            ->assertSee('Pemeriksaan sebelum kirim')->assertSee('Teks pratinjau kosong')->assertSee('campaigns/'.$c->id.'/preview', false)
            ->assertSee('Simpan template');
    }

    public function test_checks_flag_unknown_variables_and_leftover_placeholders(): void
    {
        $sales = $this->sales();
        $c = $this->campaignFor($sales, ['subject_variants' => ['Halo {{nmaa}}'], 'blocks' => [['type' => 'button', 'label' => 'Klik', 'url' => 'https://example.com']], 'body' => null]);

        $this->actingAs($sales)->get(route('campaigns.show', $c))->assertOk()->assertSee('Variabel tidak dikenal', false)->assertSee('Masih ada teks contoh');
    }

    public function test_confirm_dialogs_in_views_are_valid_javascript(): void
    {
        // Regresi: backslash + kutip di dalam atribut Alpine bukan JS sah dan membuat konfirmasi tak berfungsi.
        $bad = "confirm(\\'";

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if (str_ends_with((string) $file, '.blade.php')) {
                $this->assertStringNotContainsString($bad, (string) file_get_contents((string) $file), (string) $file);
            }
        }
    }

    public function test_show_page_ranks_the_most_engaged_recipients(): void
    {
        $sales = $this->sales();
        $c = $this->campaignFor($sales, ['blocks' => $this->blocks(), 'subject_variants' => ['S'], 'status' => 'completed']);
        $make = fn (string $name, array $at) => $this->inCompany('BGT', function () use ($c, $sales, $name, $at) {
            $customer = $this->customerWithContact($sales, $name);
            $r = new CampaignRecipient(['campaign_id' => $c->id, 'customer_id' => $customer->id, 'address' => $name.'@x.test', 'name' => 'PIC '.$name, 'token' => Str::random(40)]);
            $r->forceFill($at + ['status' => 'sent', 'sent_at' => now()])->save();

            return $r;
        });
        $quiet = $make('PT Diam', []);
        $clicker = $make('PT Klik', ['clicked_at' => now(), 'read_at' => now()]);
        $replier = $make('PT Balas', ['replied_at' => now(), 'read_at' => now()]);
        $this->inCompany('BGT', fn () => CampaignClick::query()->create(['campaign_id' => $c->id, 'recipient_id' => $clicker->id, 'url' => 'https://contoh.test/a']));

        $response = $this->actingAs($sales)->get(route('campaigns.show', $c))->assertOk()->assertSee('Paling terlibat')->assertSee('Membalas')->assertSee('1 klik');
        $names = $response->viewData('engaged')->map(fn ($e) => $e['recipient']->id)->all();

        $this->assertSame([$replier->id, $clicker->id], $names);
        $this->assertNotContains($quiet->id, $names);
    }

    public function test_number_page_shows_todays_usage_against_the_daily_cap(): void
    {
        config(['crm.campaign.daily_cap' => ['email' => 500, 'whatsapp' => 100]]);
        $sales = $this->sales();
        $number = $this->waNumber($sales);
        $c = $this->campaignFor($sales, ['channel' => 'whatsapp', 'wa_number_id' => $number->id, 'status' => 'completed', 'wa_template' => 't']);
        $customer = $this->customerWithContact($sales, 'PT Kuota');
        $this->inCompany('BGT', function () use ($c, $customer) {
            $r = new CampaignRecipient(['campaign_id' => $c->id, 'customer_id' => $customer->id, 'address' => '62811', 'name' => 'P', 'token' => Str::random(40)]);
            $r->forceFill(['status' => 'sent', 'sent_at' => now()])->save();
        });

        $this->actingAs($sales)->get(route('wa-numbers.index'))->assertOk()->assertSee('1 / 100')->assertSee('7 hari: 1 terkirim');
    }

    public function test_signature_block_fills_sales_details_and_wa_link(): void
    {
        $html = app(EmailBlocks::class)->render([['type' => 'signature']], ['sales' => 'Ayu Lestari', 'company' => 'PT Bina', 'telepon' => '0812-000', 'wa' => '+62 812 3456']);

        $this->assertStringContainsString('Ayu Lestari', $html);
        $this->assertStringContainsString('0812-000', $html);
        $this->assertStringContainsString('https://wa.me/628123456', $html);
        $this->assertStringNotContainsString('wa.me', app(EmailBlocks::class)->render([['type' => 'signature']], ['sales' => 'A', 'company' => 'B']));
        $this->assertSame([['type' => 'signature']], EmailBlocks::normalize([['type' => 'signature', 'x' => 'y']]));
    }

    public function test_scheduled_email_content_is_editable_until_one_hour_before_sending(): void
    {
        $sales = $this->sales();
        $c = $this->scheduled($sales);
        $this->inCompany('BGT', fn () => $c->forceFill(['scheduled_at' => now()->addHours(3), 'status' => 'scheduled'])->save());
        $payload = ['name' => 'Nama Baru', 'channel' => 'email', 'subject_variants' => 'Subjek baru', 'preheader' => 'Pratinjau baru', 'blocks' => [['type' => 'text', 'text' => 'Isi baru']], 'audience' => ['tier' => ['A']]];

        $this->actingAs($sales)->get(route('campaigns.edit', $c))->assertOk()->assertDontSee('Audiens');
        $this->put(route('campaigns.update', $c), $payload)->assertSessionHasNoErrors();

        $fresh = $this->inCompany('BGT', fn () => $c->fresh());
        $this->assertSame('Nama Baru', $fresh->name);
        $this->assertSame('Isi baru', $fresh->blocks[0]['text']);
        $this->assertSame('scheduled', $fresh->status->value);
        $this->assertNotSame(['tier' => ['A']], $fresh->audience);                          // audiens tetap beku

        $this->get(route('campaigns.show', $c))->assertSee('masih bisa diubah sampai');

        $this->travel(150)->minutes();
        $this->put(route('campaigns.update', $c), $payload)->assertSessionHasErrors('name');
        $this->get(route('campaigns.edit', $c))->assertRedirect(route('campaigns.show', $c));
        $this->get(route('campaigns.show', $c))->assertSee('Isi email terkunci sejak');
    }
}
