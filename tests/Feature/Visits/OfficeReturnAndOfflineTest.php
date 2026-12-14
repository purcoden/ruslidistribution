<?php

namespace Tests\Feature\Visits;

class OfficeReturnAndOfflineTest extends VisitTestCase
{
    private function done(): array
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);
        $this->checkIn($sales, $visit)->assertOk();
        $this->travel(30)->minutes();
        $this->checkOut($sales, $visit)->assertOk();

        return [$sales, $visit];
    }

    public function test_return_to_office_is_recorded_once_with_location_after_checkout(): void
    {
        [$sales, $visit] = $this->done();
        $this->travel(20)->minutes();

        $this->actingAs($sales)->postJson(route('visits.return', $visit), [])->assertStatus(422)->assertJsonValidationErrors(['lat', 'lng']);
        $this->postJson(route('visits.return', $visit), $this->gps())->assertOk()->assertJsonPath('message', 'Selamat datang kembali. Kunjungan ditutup.');

        $fresh = $this->fresh($visit);
        $this->assertNotNull($fresh->returned_office_at);
        $this->assertEqualsWithDelta(-6.2, (float) $fresh->return_lat, 0.001);
        $first = $fresh->returned_office_at;

        $this->travel(10)->minutes();
        $this->postJson(route('visits.return', $visit), $this->gps())->assertOk();            // kirim ulang: tidak mengubah
        $this->assertTrue($this->fresh($visit)->returned_office_at->equalTo($first));
        $this->get(route('visits.show', $visit))->assertSee('Kembali ke kantor')->assertSee('menit setelah check-out');
    }

    public function test_return_needs_checkout_ownership_and_permission(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);

        $this->actingAs($sales)->postJson(route('visits.return', $visit), $this->gps())->assertStatus(422);       // belum check-out
        $this->checkIn($sales, $visit)->assertOk();
        $this->travel(30)->minutes();
        $this->checkOut($sales, $visit)->assertOk();

        $this->actingAs($this->sales())->postJson(route('visits.return', $visit), $this->gps())->assertForbidden();
        $this->actingAs($this->sales('BNX'))->postJson(route('visits.return', $visit), $this->gps())->assertNotFound();
        $this->actingAs($sales)->get(route('visits.show', $visit))->assertSee('Sudah kembali ke kantor');
    }

    public function test_offline_checkin_and_checkout_keep_device_times_and_flag_the_visit_for_review(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);
        $in = now()->subHours(2)->subMinutes(50);
        $out = now()->subHours(2);

        $this->actingAs($sales)->postJson(route('visits.check-in.store', $visit), $this->gps(['offline' => 1, 'occurred_at' => $in->toIso8601String(), 'client_time' => $in->toIso8601String()]))->assertOk();
        $this->postJson(route('visits.check-out.store', $visit), $this->gps(['offline' => 1, 'occurred_at' => $out->toIso8601String(), 'client_time' => $out->toIso8601String()]) + $this->report())->assertOk();

        $fresh = $this->fresh($visit);
        $this->assertEqualsWithDelta($in->timestamp, $fresh->checked_in_at->timestamp, 2);
        $this->assertEqualsWithDelta($out->timestamp, $fresh->checked_out_at->timestamp, 2);
        $this->assertSame('pending', $fresh->review->value);
        $this->assertSame(2, $this->inCompany('BGT', fn () => $fresh->flags()->where('rule', 'offline_sync')->count()));
        $this->actingAs($this->supervisor())->get(route('visits.show', $visit))->assertSee('Dikirim setelah offline');
    }

    public function test_normal_online_requests_ignore_the_device_time_and_raise_no_offline_flag(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);

        // Perangkat mengirim offline=1 dan waktu "sekarang": tidak ada temuan.
        $this->actingAs($sales)->postJson(route('visits.check-in.store', $visit), $this->gps(['offline' => 1, 'occurred_at' => now()->toIso8601String()]))->assertOk();
        $this->assertSame(0, $this->inCompany('BGT', fn () => $this->fresh($visit)->flags()->count()));

        // Waktu perangkat di masa depan / terlalu lama tidak dipercaya.
        $other = $this->visitFor($sales);
        $this->travel(30)->minutes();
        $this->checkOut($sales, $visit, ['offline' => 1, 'occurred_at' => now()->addDay()->toIso8601String()])->assertOk();
        $this->assertEqualsWithDelta(now()->timestamp, $this->fresh($visit)->checked_out_at->timestamp, 5);
        $this->assertNotNull($other);
    }
}
