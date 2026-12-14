<?php

namespace Tests\Feature\Visits;

use App\Modules\Visits\Models\GpsLog;
use App\Modules\Visits\Models\Visit;
use App\Support\Enums\Role;
use App\Support\Enums\VisitApproval;
use Illuminate\Support\Facades\Storage;

class CheckInTest extends VisitTestCase
{
    public function test_check_in_inside_radius_starts_the_visit_and_stores_a_stamped_private_photo(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);

        $this->checkIn($sales, $visit)->assertOk()->assertJsonPath('redirect', route('visits.show', $visit));

        $fresh = $this->fresh($visit);
        $this->assertSame('in_progress', $fresh->status->value);
        $this->assertSame('none', $fresh->review->value);
        $this->assertNotNull($fresh->checked_in_at);

        $log = $this->inCompany('BGT', fn () => GpsLog::query()->where('visit_id', $visit->id)->sole());
        $this->assertTrue($log->accepted);
        $this->assertSame('in', $log->kind);
        $this->assertSame(0, $log->distance_m);
        $this->assertSame('device-1', $log->device_id);
        Storage::disk('local')->assertExists($log->photo_path);

        // Foto sudah digambar ulang sebagai JPEG tanpa EXIF dan berukuran wajar.
        $stored = Storage::disk('local')->get($log->photo_path);
        $this->assertSame('image/jpeg', (new \finfo(FILEINFO_MIME_TYPE))->buffer($stored));
        $this->assertSame(800, getimagesizefromstring($stored)[0]);
    }

    public function test_check_in_outside_radius_is_rejected_but_logged(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);

        // ~1,1 km ke utara.
        $this->checkIn($sales, $visit, ['lat' => self::LAT + 0.01])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'dari lokasi customer'));

        $this->assertSame('planned', $this->fresh($visit)->status->value);

        $log = $this->inCompany('BGT', fn () => GpsLog::query()->where('visit_id', $visit->id)->sole());
        $this->assertFalse($log->accepted);
        $this->assertGreaterThan(1000, $log->distance_m);
        $this->assertNull($log->photo_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_the_server_ignores_any_client_side_distance(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);

        $this->checkIn($sales, $visit, ['lat' => 0.0, 'lng' => 0.0, 'distance_m' => 0])->assertStatus(422);
    }

    public function test_unapproved_visit_cannot_check_in(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales, null, ['approval' => VisitApproval::Pending]);

        $this->checkIn($sales, $visit)->assertStatus(422)->assertJsonPath('message', 'Jadwal belum disetujui.');
    }

    public function test_visit_must_be_checked_in_on_its_scheduled_day(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales, null, ['scheduled_at' => now()->addDays(2)]);

        $this->checkIn($sales, $visit)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'tanggal jadwal'));
    }

    public function test_customer_without_coordinates_cannot_be_verified(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales, 'BGT', ['lat' => null, 'lng' => null]);
        $visit = $this->visitFor($sales, $customer);

        $this->checkIn($sales, $visit)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Lokasi customer belum diketahui'));
    }

    public function test_only_one_visit_can_be_in_progress_at_a_time(): void
    {
        $sales = $this->sales();
        $first = $this->visitFor($sales);
        $second = $this->visitFor($sales, null, ['scheduled_at' => now()->setTime(14, 0)]);

        $this->checkIn($sales, $first)->assertOk();
        $this->checkIn($sales, $second)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Selesaikan dulu'));
    }

    public function test_a_second_check_in_on_the_same_visit_is_rejected(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);

        $this->checkIn($sales, $visit)->assertOk();
        $this->checkIn($sales, $visit)->assertStatus(422);
        $this->assertSame(1, $this->inCompany('BGT', fn () => GpsLog::query()->where('accepted', true)->count()));
    }

    public function test_colleagues_cannot_check_in_for_someone_else(): void
    {
        $owner = $this->sales();
        $other = $this->sales();
        $visit = $this->visitFor($owner);

        $this->checkIn($other, $visit)->assertForbidden();
        $this->checkIn($this->supervisor(), $visit)->assertForbidden();
    }

    public function test_invalid_and_non_image_uploads_are_rejected(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);

        $this->checkIn($sales, $visit, [], $this->textFile())->assertStatus(422)->assertJsonPath('errors.photo.0', fn ($m) => str_contains($m, 'JPEG'));
        $this->checkIn($sales, $visit, [], $this->photo(100, 80))->assertStatus(422);

        $this->assertSame('planned', $this->fresh($visit)->status->value);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_photo_is_optional_but_location_is_required(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);

        $this->actingAs($sales)->postJson(route('visits.check-in.store', $visit), ['device_id' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['lat', 'lng']);
        $this->actingAs($sales)->postJson(route('visits.check-in.store', $visit), $this->gps())->assertOk();

        $fresh = $this->fresh($visit);
        $this->assertSame('in_progress', $fresh->status->value);
        $this->assertNull($this->inCompany('BGT', fn () => $fresh->gpsLogs()->where('kind', 'in')->value('photo_path')));
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, $this->inCompany('BGT', fn () => $fresh->flags()->count()));
        $this->get(route('visits.show', $visit))->assertSee('Check-in dilakukan tanpa foto');
        $this->get(route('visits.photo', $visit))->assertNotFound();
    }

    public function test_missing_or_out_of_range_coordinates_are_rejected(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);

        $this->actingAs($sales)->postJson(route('visits.check-in.store', $visit), ['photo' => $this->photo()])->assertStatus(422)->assertJsonValidationErrors(['lat', 'lng']);
        $this->checkIn($sales, $visit, ['lat' => 120])->assertStatus(422)->assertJsonValidationErrors('lat');
    }

    public function test_old_exif_photo_flags_the_visit_for_review_but_still_checks_in(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);

        $this->checkIn($sales, $visit, [], $this->photo(800, 600, now()->subDays(3)->format('Y:m:d H:i:s')))->assertOk();

        $fresh = $this->fresh($visit);
        $this->assertSame('in_progress', $fresh->status->value);
        $this->assertSame('pending', $fresh->review->value);
        $this->assertSame(['stale_photo'], $this->inCompany('BGT', fn () => $fresh->flags->pluck('rule.value')->all()));
    }

    public function test_low_accuracy_and_clock_skew_create_flags(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);

        $this->checkIn($sales, $visit, ['accuracy_m' => 400, 'client_time' => now()->subHour()->toIso8601String()])->assertOk();

        $flags = $this->inCompany('BGT', fn () => $this->fresh($visit)->flags->pluck('rule.value')->all());
        $this->assertEqualsCanonicalizing(['low_accuracy', 'clock_skew'], $flags);
        $this->assertSame('pending', $this->fresh($visit)->review->value);
    }

    public function test_impossible_travel_between_consecutive_check_ins_is_flagged(): void
    {
        $sales = $this->sales();
        $jakarta = $this->visitFor($sales);
        $this->checkIn($sales, $jakarta)->assertOk();
        $this->checkOut($sales, $jakarta)->assertOk();

        $surabaya = $this->customerFor($sales, 'BGT', ['lat' => -7.2575, 'lng' => 112.7521]);
        $visit = $this->visitFor($sales, $surabaya, ['scheduled_at' => now()->setTime(15, 0)]);

        $this->checkIn($sales, $visit, ['lat' => -7.2575, 'lng' => 112.7521])->assertOk();

        $this->assertSame(['impossible_travel'], $this->inCompany('BGT', fn () => $this->fresh($visit)->flags->pluck('rule.value')->all()));
    }

    public function test_photo_is_served_only_to_people_who_may_view_the_visit(): void
    {
        $owner = $this->sales();
        $visit = $this->visitFor($owner);
        $this->checkIn($owner, $visit)->assertOk();

        $this->actingAs($owner)->get(route('visits.photo', $visit))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($this->supervisor())->get(route('visits.photo', $visit))->assertOk();
        $this->actingAs($this->sales())->get(route('visits.photo', $visit))->assertForbidden();
    }

    public function test_gps_logs_are_immutable(): void
    {
        $sales = $this->sales();
        $visit = $this->visitFor($sales);
        $this->checkIn($sales, $visit)->assertOk();

        $log = $this->inCompany('BGT', fn () => GpsLog::query()->firstOrFail());

        $this->expectException(\LogicException::class);
        $this->inCompany('BGT', fn () => $log->update(['lat' => 1]));
    }

    public function test_check_in_in_another_company_is_isolated(): void
    {
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT'], 'BNX' => [Role::Sales, 'JKT']]);
        $visit = $this->visitFor($sales);

        // Perusahaan aktif BNX: kunjungan BGT tidak terlihat.
        $this->actingAs($sales)->withSession(['company_id' => $this->company('BNX')->id]);
        $this->postJson(route('visits.check-in.store', $visit), $this->gps() + ['photo' => $this->photo()])->assertNotFound();
        $this->assertSame(0, Visit::query()->withoutGlobalScopes()->where('status', 'in_progress')->count());
    }
}
