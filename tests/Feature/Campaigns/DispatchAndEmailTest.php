<?php

namespace Tests\Feature\Campaigns;

use App\Models\User;
use App\Modules\Campaigns\Mail\CampaignMail;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Suppression;
use App\Modules\Campaigns\Support\CampaignDispatcher;
use App\Support\Enums\CampaignStatus;
use Illuminate\Support\Facades\Mail;

class DispatchAndEmailTest extends CampaignTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['crm.campaign.daily_cap' => ['email' => 500, 'whatsapp' => 100], 'crm.campaign.batch_per_minute' => 30]);
    }

    /** Campaign email terjadwal dengan $n penerima, siap dikirim sekarang. */
    private function scheduledCampaign(User $owner, int $n, array $attributes = []): Campaign
    {
        foreach (range(1, $n) as $i) {
            $this->customerWithContact($owner, 'PT '.fake()->unique()->lexify('????').' '.$i);
        }

        $c = $this->campaignFor($owner, $attributes + ['subject_variants' => ['Subjek A {{nama}}', 'Subjek B']]);
        $this->actingAs($this->manager())->post(route('campaigns.schedule', $c), ['date' => now('Asia/Jakarta')->format('Y-m-d'), 'time' => now('Asia/Jakarta')->format('H:i')])->assertSessionHas('status');

        return $this->fresh($c);
    }

    private function dispatchNow(): int
    {
        return app(CampaignDispatcher::class)->run();
    }

    public function test_due_campaign_is_sent_personalised_with_subject_variants_and_completes(): void
    {
        $sales = $this->sales();
        $c = $this->scheduledCampaign($sales, 4);

        $this->assertSame(4, $this->dispatchNow());

        Mail::assertSentCount(4);
        $recipients = $this->recipients($c);
        $this->assertTrue($recipients->every(fn ($r) => $r->status->value === 'sent' && $r->sent_at !== null));
        $this->assertSame('completed', $this->fresh($c)->status->value);
        $this->assertNotNull($this->fresh($c)->started_at);

        Mail::assertSent(CampaignMail::class, function (CampaignMail $m) use ($recipients) {
            $r = $recipients->first();

            return $m->hasTo($r->address) && $m->subjectLine === 'Subjek A PIC '.$this->inCompany('BGT', fn () => $r->customer()->first()->name)
                && str_contains($m->bodyHtml, '<strong>PT Bina Global Transport</strong>')
                && $m->unsubscribeUrl === route('unsubscribe.show', $r->token)
                && $m->hasReplyTo($m->replyToEmail);
        });
        Mail::assertSent(CampaignMail::class, fn (CampaignMail $m) => $m->subjectLine === 'Subjek B');
    }

    public function test_future_campaigns_and_paused_or_cancelled_ones_are_not_sent(): void
    {
        $sales = $this->sales();
        $c = $this->scheduledCampaign($sales, 2);

        $this->inCompany('BGT', fn () => $c->forceFill(['scheduled_at' => now()->addHour()])->save());
        $this->assertSame(0, $this->dispatchNow());

        $this->inCompany('BGT', fn () => $c->forceFill(['scheduled_at' => now()->subMinute(), 'status' => CampaignStatus::Paused])->save());
        $this->assertSame(0, $this->dispatchNow());

        $this->inCompany('BGT', fn () => $c->forceFill(['status' => CampaignStatus::Draft])->save());
        $this->assertSame(0, $this->dispatchNow());
        Mail::assertNothingSent();
    }

    public function test_nothing_is_sent_outside_the_send_window(): void
    {
        $sales = $this->sales();
        $this->scheduledCampaign($sales, 2);

        $this->travelTo(now('Asia/Jakarta')->setTime(22, 30));
        $this->assertSame(0, $this->dispatchNow());
        $this->travelTo(now('Asia/Jakarta')->setTime(5, 0));
        $this->assertSame(0, $this->dispatchNow());
        Mail::assertNothingSent();

        $this->travelTo(now('Asia/Jakarta')->addDay()->setTime(7, 0));
        $this->assertSame(2, $this->dispatchNow());
    }

    public function test_daily_cap_is_per_sales_across_campaigns_and_resumes_the_next_day(): void
    {
        config(['crm.campaign.daily_cap' => ['email' => 5, 'whatsapp' => 100], 'crm.campaign.batch_per_minute' => 3]);
        $sales = $this->sales();
        $c = $this->scheduledCampaign($sales, 7);

        $this->assertSame(3, $this->dispatchNow());   // batas per menit
        $this->assertSame(2, $this->dispatchNow());   // sisa kuota hari ini (5 - 3)
        $this->assertSame(0, $this->dispatchNow());   // kuota habis
        Mail::assertSentCount(5);
        $this->assertSame('sending', $this->fresh($c)->status->value);
        $this->assertSame(2, $this->recipients($c)->where('status.value', 'pending')->count());

        // Campaign lain milik sales yang sama ikut dibatasi kuota yang sama.
        $other = $this->scheduledCampaign($sales, 1);
        $this->assertSame(0, $this->dispatchNow());
        $this->assertSame('sending', $this->fresh($other)->status->value);
        $this->assertSame('pending', $this->recipients($other)->first()->status->value);

        // Sales lain punya kuotanya sendiri.
        $this->scheduledCampaign($this->sales(), 2);
        $this->assertSame(2, $this->dispatchNow());

        $this->travelTo(now()->addDay());
        // Kuota 5 lagi: 2 sisa campaign pertama + 3 dari campaign kedua (audiensnya semua customer sales ini).
        $this->assertSame(5, $this->dispatchNow());
        $this->assertSame(0, $this->recipients($c)->where('status.value', 'pending')->count());
        $this->assertSame('completed', $this->fresh($c)->status->value);
    }

    public function test_unsubscribed_between_scheduling_and_sending_is_skipped(): void
    {
        $sales = $this->sales();
        $c = $this->scheduledCampaign($sales, 2);
        $first = $this->recipients($c)->first();
        $this->inCompany('BGT', fn () => Suppression::add('email', $first->address, 'unsubscribe'));

        $this->dispatchNow();

        Mail::assertSentCount(1);
        $r = $this->inCompany('BGT', fn () => $first->fresh());
        $this->assertSame('skipped', $r->status->value);
        $this->assertSame('Penerima berhenti berlangganan.', $r->error);
    }

    public function test_cancel_skips_everything_that_is_still_waiting(): void
    {
        $sales = $this->sales();
        $c = $this->scheduledCampaign($sales, 3);
        $this->actingAs($sales)->post(route('campaigns.cancel', $c));

        $this->assertSame(0, $this->dispatchNow());
        $this->assertSame(3, $this->recipients($c)->where('status.value', 'skipped')->count());
        Mail::assertNothingSent();
    }

    public function test_failures_are_recorded_and_can_be_retried(): void
    {
        $sales = $this->sales();
        $c = $this->scheduledCampaign($sales, 2);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP connection refused'));
        Mail::shouldReceive('to')->once()->andReturnSelf();
        Mail::shouldReceive('send')->once();

        $this->dispatchNow();

        $statuses = $this->recipients($c)->map(fn ($r) => $r->status->value)->all();
        $this->assertSame(['failed', 'sent'], $statuses);
        $this->assertStringContainsString('SMTP connection refused', $this->recipients($c)->first()->error);
        $this->assertSame('completed', $this->fresh($c)->status->value);

        $this->actingAs($sales)->post(route('campaigns.retry', $c))->assertSessionHas('status', '1 penerima dikirim ulang.');
        $this->assertSame('sending', $this->fresh($c)->status->value);
        $this->assertSame('pending', $this->recipients($c)->first()->status->value);
    }

    public function test_stuck_queued_recipients_are_released_again(): void
    {
        $sales = $this->sales();
        $c = $this->scheduledCampaign($sales, 1);
        $r = $this->recipients($c)->first();
        $this->inCompany('BGT', fn () => $r->forceFill(['status' => 'queued', 'queued_at' => now()->subHour()])->save());
        $this->inCompany('BGT', fn () => $c->forceFill(['status' => 'sending', 'started_at' => now()->subHour()])->save());

        $this->assertSame(1, $this->dispatchNow());
        $this->assertSame('sent', $this->recipients($c)->first()->status->value);
    }

    public function test_company_isolation_in_the_dispatcher(): void
    {
        $o = $this->sales('BNX');
        $this->customerWithContact($o, 'PT Punya BNX', [], [], 'BNX');
        $c = $this->campaignFor($o, [], 'BNX');
        $this->actingAs($this->manager('BNX'))->post(route('campaigns.schedule', $c), ['date' => now('Asia/Jakarta')->format('Y-m-d'), 'time' => now('Asia/Jakarta')->format('H:i')]);
        $this->scheduledCampaign($this->sales(), 1);

        $this->assertSame(2, $this->dispatchNow());

        Mail::assertSent(CampaignMail::class, fn (CampaignMail $m) => $m->company->code === 'BNX' && $m->hasTo('pt-punya-bnx@contoh.test'));
        Mail::assertSent(CampaignMail::class, fn (CampaignMail $m) => $m->company->code === 'BGT');
    }

    // ---- Isi email ----

    public function test_email_body_is_markdown_without_raw_html_and_has_unsubscribe_and_tracking(): void
    {
        $sales = $this->sales();
        $c = $this->scheduledCampaign($sales, 1, ['body' => "Halo {{nama}},\n\n<script>alert(1)</script>\n\n- Poin **satu**\n- [Tautan](https://contoh.test/x)\n\n[Jahat](javascript:alert(1))"]);
        $this->dispatchNow();

        Mail::assertSent(CampaignMail::class, function (CampaignMail $m) {
            $html = $m->render();

            return str_contains($html, '<strong>satu</strong>') && str_contains($html, 'href="https://contoh.test/x"')
                && ! str_contains($html, '<script>') && ! str_contains($html, 'javascript:')
                && str_contains($html, 'Berhenti berlangganan') && str_contains($html, '/t/o/') && str_contains($html, 'PT Bina Global Transport')
                && $m->headers()->text['List-Unsubscribe-Post'] === 'List-Unsubscribe=One-Click';
        });
        $this->assertNotNull($c);
    }

    public function test_test_send_goes_only_to_the_requester_without_tracking(): void
    {
        $sales = $this->sales();
        $c = $this->campaignFor($sales);

        $this->actingAs($sales)->post(route('campaigns.test', $c))->assertSessionHas('status', 'Email tes dikirim ke '.$sales->email.'.');

        Mail::assertSent(CampaignMail::class, fn (CampaignMail $m) => $m->hasTo($sales->email) && str_starts_with($m->subjectLine, '[TES] ')
            && $m->pixelUrl === null && $m->unsubscribeUrl === null);
        $this->actingAs($this->sales())->post(route('campaigns.test', $c))->assertForbidden();
        $this->assertSame(0, $this->recipients($c)->count());
    }

    public function test_dispatch_command_runs(): void
    {
        $this->artisan('campaigns:dispatch')->expectsOutputToContain('0 pesan')->assertSuccessful();
    }
}
