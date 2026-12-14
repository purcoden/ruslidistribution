<?php

namespace Tests\Feature\Campaigns;

use App\Modules\Campaigns\Support\DomainHealth;
use Illuminate\Support\Facades\Cache;

class DomainHealthTest extends CampaignTestCase
{
    private function health(array $dns): DomainHealth
    {
        Cache::flush();

        return new DomainHealth(fn (string $name, string $type) => $dns["$type:$name"] ?? []);
    }

    public function test_healthy_domain_passes_every_check(): void
    {
        config(['crm.campaign.dkim_selector' => 'k1']);
        $rows = collect($this->health([
            'TXT:bina.co.id' => ['v=spf1 include:_spf.google.com ~all'], 'TXT:_dmarc.bina.co.id' => ['v=DMARC1; p=quarantine'],
            'TXT:k1._domainkey.bina.co.id' => ['v=DKIM1; k=rsa; p=AAA'], 'MX:bina.co.id' => ['mx.bina.co.id'],
        ])->check('bina.co.id'))->keyBy('label');

        foreach (['SPF', 'DKIM', 'DMARC', 'MX'] as $l) {
            $this->assertSame('ok', $rows[$l]['status'], $l);
        }
        $this->assertStringContainsString('quarantine', $rows['DMARC']['detail']);
    }

    public function test_missing_records_warn_and_unreachable_dns_is_unknown(): void
    {
        $rows = collect($this->health([])->check('kosong.test'))->keyBy('label');
        $this->assertSame('warn', $rows['SPF']['status']);
        $this->assertSame('warn', $rows['DMARC']['status']);
        $this->assertSame('warn', $rows['MX']['status']);
        $this->assertSame('unknown', $rows['DKIM']['status']);           // selector belum diatur

        Cache::flush();
        $down = collect((new DomainHealth(fn () => null))->check('putus.test'))->keyBy('label');
        $this->assertSame('unknown', $down['SPF']['status']);
    }

    public function test_placeholder_sender_domain_is_flagged_and_the_panel_shows_on_a_draft(): void
    {
        config(['mail.from.address' => 'noreply@example.com']);
        $this->assertSame('warn', (new DomainHealth)->check()[0]['status']);

        $sales = $this->sales();
        $c = $this->campaignFor($sales);
        $this->actingAs($sales)->get(route('campaigns.show', $c))->assertOk()->assertSee('Kesehatan domain pengirim')->assertSee('MAIL_FROM_ADDRESS belum diisi');
    }
}
