<?php

namespace Tests\Feature\Campaigns;

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Suppression;
use App\Modules\Campaigns\Support\AudienceBuilder;
use App\Modules\Customers\Models\Contact;
use App\Support\Enums\CampaignChannel;
use App\Support\Enums\Role;

class AudienceAndFlowTest extends CampaignTestCase
{
    // ---- Audiens ----

    public function test_audience_respects_visibility_filters_dedupe_invalid_addresses_and_suppression(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $this->customerWithContact($a, 'PT Satu', ['tier' => 'A', 'city' => 'Jakarta']);
        $this->customerWithContact($a, 'PT Dua', ['tier' => 'B', 'city' => 'Bekasi']);
        $this->customerWithContact($b, 'PT Milik B', ['tier' => 'A']);
        $this->customerWithContact($a, 'PT Email Rusak', ['tier' => 'A'], ['email' => 'bukan-email']);
        $dupe = $this->customerWithContact($a, 'PT Kembar', ['tier' => 'A'], ['email' => 'pt-satu@contoh.test']);
        $blocked = $this->customerWithContact($a, 'PT Berhenti', ['tier' => 'A']);
        $this->inCompany('BGT', fn () => Suppression::add('email', 'PT-Berhenti@contoh.test', 'unsubscribe'));
        $inactive = $this->customerWithContact($a, 'PT Kontak Nonaktif', ['tier' => 'A']);
        $this->inCompany('BGT', fn () => Contact::query()->where('customer_id', $inactive->id)->update(['active' => false]));

        $rows = $this->inCompany('BGT', fn () => app(AudienceBuilder::class)->build($a, CampaignChannel::Email, []));
        $addresses = array_column($rows, 'address');

        $this->assertEqualsCanonicalizing(['pt-satu@contoh.test', 'pt-dua@contoh.test'], $addresses);
        $this->assertNotContains('pt-milik-b@contoh.test', $addresses);

        $tierA = $this->inCompany('BGT', fn () => app(AudienceBuilder::class)->build($a, CampaignChannel::Email, ['tier' => ['A']]));
        $this->assertSame(['pt-satu@contoh.test'], array_column($tierA, 'address'));

        $city = $this->inCompany('BGT', fn () => app(AudienceBuilder::class)->build($a, CampaignChannel::Email, ['city' => 'Bekasi']));
        $this->assertSame(['pt-dua@contoh.test'], array_column($city, 'address'));

        $limited = $this->inCompany('BGT', fn () => app(AudienceBuilder::class)->build($a, CampaignChannel::Email, [], 1));
        $this->assertCount(1, $limited);
        $this->assertNotNull($dupe);
        $this->assertNotNull($blocked);
    }

    public function test_whatsapp_audience_uses_normalised_numbers_and_skips_contacts_without_one(): void
    {
        $a = $this->sales();
        $this->customerWithContact($a, 'PT Ada WA', [], ['whatsapp_e164' => '0812-3456-7890']);
        $this->customerWithContact($a, 'PT Tanpa WA', [], ['whatsapp_e164' => null]);

        $rows = $this->inCompany('BGT', fn () => app(AudienceBuilder::class)->build($a, CampaignChannel::WhatsApp, []));

        $this->assertSame(['6281234567890'], array_column($rows, 'address'));
    }

    public function test_manager_sees_the_whole_company_but_never_another_company(): void
    {
        $a = $this->sales();
        $o = $this->sales('BNX');
        $this->customerWithContact($a, 'PT Punya BGT');
        $this->customerWithContact($o, 'PT Punya BNX', [], [], 'BNX');

        $rows = $this->inCompany('BGT', fn () => app(AudienceBuilder::class)->build($this->manager(), CampaignChannel::Email, []));

        $this->assertSame(['pt-punya-bgt@contoh.test'], array_column($rows, 'address'));
    }

    // ---- Membuat dan mengubah draft ----

    public function test_create_email_draft_and_validation(): void
    {
        $sales = $this->sales();
        $this->actingAs($sales);

        $this->post(route('campaigns.store'), $this->payload())->assertRedirect();
        $c = $this->inCompany('BGT', fn () => Campaign::query()->sole());
        $this->assertSame('draft', $c->status->value);
        $this->assertSame($sales->id, $c->owner_id);
        $this->assertCount(2, $c->subject_variants);

        $this->post(route('campaigns.store'), $this->payload(['name' => '']))->assertSessionHasErrors('name');
        $this->post(route('campaigns.store'), $this->payload(['subject_variants' => '']))->assertSessionHasErrors('subject_variants');
        $this->post(route('campaigns.store'), $this->payload(['subject_variants' => "1\n2\n3\n4\n5\n6"]))->assertSessionHasErrors('subject_variants');
        $this->post(route('campaigns.store'), $this->payload(['body' => '']))->assertSessionHasErrors('body');
        $this->post(route('campaigns.store'), $this->payload(['channel' => 'sms']))->assertSessionHasErrors('channel');
        $this->post(route('campaigns.store'), $this->payload(['audience' => ['tier' => ['Z']]]))->assertSessionHasErrors('audience.tier.0');
        $this->assertSame(1, $this->inCompany('BGT', fn () => Campaign::query()->count()));
    }

    public function test_whatsapp_draft_requires_own_active_number_and_valid_template_name(): void
    {
        $sales = $this->sales();
        $other = $this->sales();
        $mine = $this->waNumber($sales, '1');
        $theirs = $this->waNumber($other, '2');
        $this->actingAs($sales);
        $wa = ['name' => 'WA promo', 'channel' => 'whatsapp', 'wa_template' => 'penawaran_freight', 'wa_language' => 'id', 'wa_params' => "{{nama}}\n{{company}}"];

        $this->post(route('campaigns.store'), $wa)->assertSessionHasErrors('wa_number_id');
        $this->post(route('campaigns.store'), $wa + ['wa_number_id' => $theirs->id])->assertSessionHasErrors('wa_number_id');
        $this->post(route('campaigns.store'), array_replace($wa, ['wa_number_id' => $mine->id, 'wa_template' => 'Penawaran Freight!']))->assertSessionHasErrors('wa_template');

        $this->post(route('campaigns.store'), $wa + ['wa_number_id' => $mine->id])->assertRedirect();
        $c = $this->inCompany('BGT', fn () => Campaign::query()->sole());
        $this->assertSame(['{{nama}}', '{{company}}'], $c->wa_params);
        $this->assertNull($c->body);
    }

    public function test_only_drafts_are_editable_and_only_by_owner_side(): void
    {
        $sales = $this->sales();
        $c = $this->campaignFor($sales);

        $this->actingAs($this->sales())->get(route('campaigns.edit', $c))->assertForbidden();
        $this->actingAs($sales)->put(route('campaigns.update', $c), $this->payload(['name' => 'Baru']))->assertRedirect(route('campaigns.show', $c));
        $this->assertSame('Baru', $this->fresh($c)->name);

        $this->inCompany('BGT', fn () => $c->forceFill(['status' => 'scheduled'])->save());
        $this->actingAs($sales)->get(route('campaigns.edit', $c))->assertRedirect(route('campaigns.show', $c));
        $this->actingAs($sales)->delete(route('campaigns.destroy', $c))->assertSessionHasErrors('status');
    }

    // ---- Jadwal dan approval ----

    private function scheduleInput(string $when = '+1 day'): array
    {
        $at = now('Asia/Jakarta')->modify($when);

        return ['date' => $at->format('Y-m-d'), 'time' => $at->format('H:i')];
    }

    public function test_sales_schedule_snapshots_recipients_and_waits_for_approval(): void
    {
        $sales = $this->sales();
        $this->customerWithContact($sales, 'PT Satu');
        $this->customerWithContact($sales, 'PT Dua');
        $this->customerWithContact($sales, 'PT Tiga');
        $c = $this->campaignFor($sales, ['subject_variants' => ['Subjek A', 'Subjek B']]);

        $this->actingAs($sales)->post(route('campaigns.schedule', $c), $this->scheduleInput())->assertSessionHas('status', 'Campaign diajukan. Akan terkirim setelah disetujui supervisor.');

        $fresh = $this->fresh($c);
        $this->assertSame('pending_approval', $fresh->status->value);
        $recipients = $this->recipients($c);
        $this->assertCount(3, $recipients);
        $this->assertCount(3, $recipients->pluck('token')->unique());
        $this->assertSame([0, 1, 0], $recipients->pluck('subject_idx')->all());
        $this->assertSame('pending', $recipients->first()->status->value);
    }

    public function test_supervisor_approves_then_the_campaign_is_scheduled(): void
    {
        $sales = $this->sales();
        $this->customerWithContact($sales, 'PT Satu');
        $c = $this->campaignFor($sales);
        $this->actingAs($sales)->post(route('campaigns.schedule', $c), $this->scheduleInput());

        $this->actingAs($sales)->patch(route('campaigns.approval', $c), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->supervisor('BGT', 'SBY'))->patch(route('campaigns.approval', $c), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->supervisor())->patch(route('campaigns.approval', $c), ['decision' => 'approve'])->assertSessionHas('status');

        $this->assertSame('scheduled', $this->fresh($c)->status->value);
    }

    public function test_rejection_returns_to_draft_drops_the_snapshot_and_needs_a_reason(): void
    {
        $sales = $this->sales();
        $this->customerWithContact($sales, 'PT Satu');
        $c = $this->campaignFor($sales);
        $this->actingAs($sales)->post(route('campaigns.schedule', $c), $this->scheduleInput());
        $spv = $this->supervisor();

        $this->actingAs($spv)->patch(route('campaigns.approval', $c), ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->actingAs($spv)->patch(route('campaigns.approval', $c), ['decision' => 'reject', 'note' => 'Subjek terlalu spam'])->assertSessionHas('status');

        $fresh = $this->fresh($c);
        $this->assertSame('draft', $fresh->status->value);
        $this->assertNull($fresh->scheduled_at);
        $this->assertCount(0, $this->recipients($c));
        $this->actingAs($sales)->get(route('campaigns.show', $c))->assertSee('Dikembalikan approver: Subjek terlalu spam');
    }

    public function test_supervisor_and_above_schedule_without_approval(): void
    {
        $spv = $this->supervisor();
        $this->customerWithContact($spv, 'PT Satu');
        $c = $this->campaignFor($spv);

        $this->actingAs($spv)->post(route('campaigns.schedule', $c), $this->scheduleInput())->assertSessionHas('status');

        $this->assertSame('scheduled', $this->fresh($c)->status->value);
    }

    public function test_schedule_validation_incomplete_content_and_empty_audience(): void
    {
        $sales = $this->sales();
        $c = $this->campaignFor($sales);
        $this->actingAs($sales);

        $this->post(route('campaigns.schedule', $c), $this->scheduleInput())->assertSessionHasErrors('audience');
        $this->post(route('campaigns.schedule', $c), ['date' => now()->subDay()->format('Y-m-d'), 'time' => '09:00'])->assertSessionHasErrors('date');
        $this->post(route('campaigns.schedule', $c), [])->assertSessionHasErrors(['date', 'time']);

        $this->customerWithContact($sales, 'PT Satu');
        $this->inCompany('BGT', fn () => $c->forceFill(['body' => null])->save());
        $this->post(route('campaigns.schedule', $c), $this->scheduleInput())->assertSessionHasErrors('status');

        $this->assertSame('draft', $this->fresh($c)->status->value);
    }

    public function test_pause_resume_cancel_and_colleagues_cannot_touch_it(): void
    {
        $sales = $this->sales();
        $this->customerWithContact($sales, 'PT Satu');
        $c = $this->campaignFor($sales);
        $this->actingAs($this->supervisor('BGT', 'SBY'))->post(route('campaigns.schedule', $c), $this->scheduleInput())->assertForbidden();
        $this->inCompany('BGT', fn () => $c->forceFill(['status' => 'scheduled', 'scheduled_at' => now()->addDay()])->save());

        $this->actingAs($this->sales())->post(route('campaigns.pause', $c))->assertForbidden();
        $this->actingAs($sales)->post(route('campaigns.pause', $c))->assertSessionHas('status', 'Campaign dijeda.');
        $this->assertSame('paused', $this->fresh($c)->status->value);
        $this->post(route('campaigns.pause', $c))->assertSessionHasErrors('status');
        $this->post(route('campaigns.resume', $c));
        $this->assertSame('scheduled', $this->fresh($c)->status->value);
        $this->post(route('campaigns.cancel', $c));
        $this->assertSame('cancelled', $this->fresh($c)->status->value);
        $this->post(route('campaigns.cancel', $c))->assertSessionHasErrors('status');
    }

    public function test_list_scope_and_company_isolation(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $this->campaignFor($a, ['name' => 'Camp-A']);
        $this->campaignFor($b, ['name' => 'Camp-B']);
        $o = $this->sales('BNX');
        $this->campaignFor($o, ['name' => 'Camp-BNX'], 'BNX');

        $this->actingAs($a)->get(route('campaigns.index'))->assertSee('Camp-A')->assertDontSee('Camp-B')->assertDontSee('Camp-BNX');
        $this->actingAs($this->supervisor())->get(route('campaigns.index'))->assertSee('Camp-A')->assertSee('Camp-B')->assertDontSee('Camp-BNX');
        $other = $this->inCompany('BGT', fn () => Campaign::query()->where('name', 'Camp-B')->sole());
        $this->actingAs($a)->get(route('campaigns.show', $other))->assertForbidden();
    }

    public function test_show_page_reports_audience_quota_and_hides_actions_from_direksi(): void
    {
        $sales = $this->sales();
        $this->customerWithContact($sales, 'PT Satu');
        $c = $this->campaignFor($sales);

        $this->actingAs($sales)->get(route('campaigns.show', $c))->assertOk()->assertSee('1 penerima')->assertSee('Batas kirim 500/hari')->assertSee('Jadwalkan');
        $direksi = $this->userWith(['BGT' => Role::Direksi]);
        $this->actingAs($direksi)->get(route('campaigns.show', $c))->assertOk()->assertDontSee('Jadwalkan kirim otomatis');
        $this->actingAs($direksi)->get(route('campaigns.create'))->assertForbidden();
    }

    public function test_create_and_edit_forms_render_for_both_channels_with_literal_tokens(): void
    {
        $sales = $this->sales();
        $this->waNumber($sales);
        $c = $this->campaignFor($sales);

        $this->actingAs($sales)->get(route('campaigns.create', ['channel' => 'email']))->assertOk()->assertSee('Halo {{nama}}, penawaran freight', false)->assertSee('Yth. {{nama}},', false)->assertSee('Blok konten')->assertDontSee('<?php', false);
        $this->actingAs($sales)->get(route('campaigns.create', ['channel' => 'whatsapp']))->assertOk()->assertSee('Nomor pengirim')->assertSee('WA '.$sales->name);
        $this->actingAs($sales)->get(route('campaigns.edit', $c))->assertOk()->assertSee('Halo {{nama}}', false);
        $this->actingAs($sales)->get(route('wa-numbers.index'))->assertOk();
        $this->actingAs($sales)->get(route('wa-inbox.index'))->assertOk();
    }
}
