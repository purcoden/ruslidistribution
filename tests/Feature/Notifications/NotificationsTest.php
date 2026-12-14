<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\WaNumber;
use App\Modules\Campaigns\Support\CampaignDispatcher;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Pipeline\Actions\AssignLead;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\RateInquiry;
use App\Modules\Visits\Models\LocationCorrection;
use App\Modules\Visits\Models\Visit;
use App\Notifications\AppNotification;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        Mail::fake();
        $this->travelTo(now('Asia/Jakarta')->setTime(10, 0));
    }

    private function sales(string $company = 'BGT', string $branch = 'JKT'): User
    {
        return $this->userWith([$company => [Role::Sales, $branch]]);
    }

    private function supervisor(string $branch = 'JKT'): User
    {
        return $this->userWith(['BGT' => [Role::Supervisor, $branch]]);
    }

    private function manager(?string $branch = null): User
    {
        return $this->userWith(['BGT' => $branch ? [Role::Manager, $branch] : Role::Manager]);
    }

    private function customerFor(User $owner, array $attrs = [], string $company = 'BGT'): Customer
    {
        return $this->inCompany($company, fn () => Customer::factory()->create($attrs + ['owner_id' => $owner->id, 'branch_id' => $this->branchOf($company, 'JKT')->id]));
    }

    /** @return Collection<int, DatabaseNotification> */
    private function inbox(User $user, ?string $type = null)
    {
        return DatabaseNotification::query()->where('notifiable_id', $user->id)->get()
            ->filter(fn ($n) => $type === null || $n->data['type'] === $type)->values();
    }

    // ---- Notifier ----

    public function test_notifier_dedupes_skips_inactive_and_excluded_and_never_stores_external_urls(): void
    {
        $a = $this->sales();
        $inactive = $this->sales();
        $inactive->forceFill(['active' => false])->save();
        $self = $this->sales();

        $sent = $this->inCompany('BGT', fn () => app(Notifier::class)->send([$a, $a, $inactive, $self, null], 'x', 'Judul', 'Isi', 'https://jahat.example/phish', $self->id));

        $this->assertSame(1, $sent);
        $n = $this->inbox($a)->sole();
        $this->assertSame($this->company('BGT')->id, $n->data['company_id']);
        $this->assertNull($n->data['url']);
        $this->assertSame(0, $this->inbox($inactive)->count() + $this->inbox($self)->count());

        $this->inCompany('BGT', fn () => app(Notifier::class)->send($a, 'x', 'T', null, '//jahat.example'));
        $this->inCompany('BGT', fn () => app(Notifier::class)->send($a, 'x', 'T', null, '/visits/1'));
        $urls = $this->inbox($a)->pluck('data.url')->all();
        $this->assertContains('/visits/1', $urls);
        $this->assertCount(2, array_filter($urls, 'is_null'));
    }

    public function test_notifier_does_nothing_without_a_company_context(): void
    {
        $this->assertSame(0, app(Notifier::class)->send($this->sales(), 'x', 'T'));
    }

    public function test_approvers_follow_permission_branch_and_level(): void
    {
        $spvJkt = $this->supervisor('JKT');
        $spvSby = $this->supervisor('SBY');
        $mgrAll = $this->manager();
        $mgrSby = $this->manager('SBY');
        $direksi = $this->userWith(['BGT' => Role::Direksi]);
        $sales = $this->sales();
        $jkt = $this->branchOf('BGT', 'JKT')->id;

        $ids = $this->inCompany('BGT', fn () => app(Notifier::class)->approvers('visits.approve', $jkt)->pluck('id')->all());

        $this->assertEqualsCanonicalizing([$spvJkt->id, $mgrAll->id], array_values(array_intersect($ids, [$spvJkt->id, $spvSby->id, $mgrAll->id, $mgrSby->id, $direksi->id, $sales->id])));
        $this->assertNotContains($direksi->id, $ids);
    }

    // ---- Pemicu ----

    public function test_assigning_a_lead_notifies_the_new_owner(): void
    {
        $sales = $this->sales();
        $customer = $this->customerFor($sales, ['owner_id' => null]);
        $opp = $this->inCompany('BGT', fn () => Opportunity::factory()->create(['customer_id' => $customer->id, 'branch_id' => $customer->branch_id]));

        $this->inCompany('BGT', fn () => app(AssignLead::class)->handle($opp, $sales));

        $n = $this->inbox($sales, 'lead_assigned')->sole();
        $this->assertSame('/opportunities/'.$opp->id, $n->data['url']);
        $this->assertSame($customer->name, $n->data['body']);
    }

    public function test_visit_schedule_approval_and_flagged_check_in_notify_the_right_people(): void
    {
        $sales = $this->sales();
        $spv = $this->supervisor('JKT');
        $otherBranch = $this->supervisor('SBY');
        $customer = $this->customerFor($sales, ['lat' => -6.2, 'lng' => 106.8]);

        $this->actingAs($sales)->post(route('visits.store'), ['customer_id' => $customer->id, 'date' => now()->format('Y-m-d'), 'time' => '10:00', 'purpose' => 'Perkenalan']);
        $visit = $this->inCompany('BGT', fn () => Visit::query()->sole());

        $this->assertSame('/visits/'.$visit->id, $this->inbox($spv, 'visit_approval')->sole()->data['url']);
        $this->assertCount(0, $this->inbox($otherBranch, 'visit_approval'));
        $this->assertCount(0, $this->inbox($sales, 'visit_approval'));

        $this->actingAs($spv)->patch(route('visits.approval', $visit), ['decision' => 'reject', 'note' => 'Bentrok'])->assertSessionHas('status');
        $n = $this->inbox($sales, 'visit_decision')->sole();
        $this->assertSame('Jadwal kunjungan ditolak', $n->data['title']);
        $this->assertStringContainsString('Bentrok', $n->data['body']);
        $this->assertCount(0, $this->inbox($spv, 'visit_decision'));
    }

    public function test_flagged_check_in_asks_supervisors_to_review(): void
    {
        $sales = $this->sales();
        $spv = $this->supervisor('JKT');
        $customer = $this->customerFor($sales, ['lat' => -6.2, 'lng' => 106.8]);
        $visit = $this->inCompany('BGT', fn () => Visit::factory()->create(['customer_id' => $customer->id, 'user_id' => $sales->id, 'branch_id' => $customer->branch_id]));
        $image = imagecreatetruecolor(800, 600);
        $path = tempnam(sys_get_temp_dir(), 'p');
        imagejpeg($image, $path);

        Storage::fake('local');
        $this->actingAs($sales)->postJson(route('visits.check-in.store', $visit), [
            'lat' => -6.2, 'lng' => 106.8, 'accuracy_m' => 900, 'client_time' => now()->toIso8601String(),
            'photo' => new UploadedFile($path, 'c.jpg', 'image/jpeg', null, true),
        ])->assertOk();

        $this->assertSame('Kunjungan perlu direview', $this->inbox($spv, 'visit_review')->sole()->data['title']);
    }

    public function test_quotation_approval_request_and_decision(): void
    {
        $sales = $this->sales();
        $mgr = $this->manager();
        $customer = $this->customerFor($sales);
        $this->actingAs($sales)->post(route('quotations.store'), [
            'customer_id' => $customer->id, 'title' => 'FCL', 'currency' => 'IDR', 'valid_until' => now()->addWeek()->format('Y-m-d'), 'tax_rate' => 0,
            'items' => [['description' => 'Freight', 'qty' => 1, 'unit_price' => '10.000.000', 'unit_cost' => '9.800.000']],
        ]);
        $q = Quotation::query()->withoutGlobalScopes()->sole();

        $this->post(route('quotations.submit', $q));
        $this->assertStringContainsString('margin 2', $this->inbox($mgr, 'quotation_approval')->sole()->data['body']);

        $this->actingAs($mgr)->patch(route('quotations.approval', $q), ['decision' => 'approve']);
        $this->assertSame('Quotation disetujui', $this->inbox($sales, 'quotation_decision')->sole()->data['title']);
    }

    public function test_campaign_approval_decision_and_completion(): void
    {
        $sales = $this->sales();
        $spv = $this->supervisor();
        $this->customerFor($sales, ['name' => 'PT Satu']);
        $this->inCompany('BGT', fn () => Contact::query()->create(['customer_id' => Customer::query()->first()->id, 'name' => 'Budi', 'email' => 'budi@contoh.test']));
        $c = $this->inCompany('BGT', fn () => Campaign::factory()->create(['owner_id' => $sales->id, 'branch_id' => $this->branchOf('BGT', 'JKT')->id]));
        $at = now('Asia/Jakarta');

        $this->actingAs($sales)->post(route('campaigns.schedule', $c), ['date' => $at->format('Y-m-d'), 'time' => $at->format('H:i')]);
        $this->assertSame('Campaign menunggu approval', $this->inbox($spv, 'campaign_approval')->sole()->data['title']);

        $this->actingAs($spv)->patch(route('campaigns.approval', $c), ['decision' => 'approve']);
        $this->assertSame('Campaign disetujui', $this->inbox($sales, 'campaign_decision')->sole()->data['title']);

        app(CampaignDispatcher::class)->run();
        app(CampaignDispatcher::class)->run();
        $done = $this->inbox($sales, 'campaign_done')->sole();
        $this->assertStringContainsString('1 terkirim', $done->data['body']);
    }

    public function test_rate_inquiry_task_assignment_and_location_request(): void
    {
        $sales = $this->sales();
        $spv = $this->supervisor();
        $customer = $this->customerFor($sales, ['lat' => null, 'lng' => null]);

        $this->actingAs($sales)->post(route('rate-inquiries.store'), ['customer_id' => $customer->id, 'service_type' => 'ocean_fcl', 'origin' => 'A', 'destination' => 'B', 'cargo' => 'X']);
        $inquiry = RateInquiry::query()->withoutGlobalScopes()->sole();
        $this->assertSame('Permintaan harga baru', $this->inbox($spv, 'rate_request')->sole()->data['title']);

        $this->actingAs($spv)->patch(route('rate-inquiries.answer', $inquiry), ['currency' => 'IDR', 'answer_cost' => '5000000']);
        $this->assertSame('Harga dari pricing sudah masuk', $this->inbox($sales, 'rate_answered')->sole()->data['title']);

        $this->actingAs($spv)->post(route('tasks.store'), ['title' => 'Hubungi PT X', 'type' => 'call', 'due_date' => now()->format('Y-m-d'), 'assignee_id' => $sales->id]);
        $this->assertSame('Hubungi PT X', $this->inbox($sales, 'task_assigned')->sole()->data['body']);
        $this->post(route('tasks.store'), ['title' => 'Untuk diri sendiri', 'type' => 'call', 'due_date' => now()->format('Y-m-d')]);
        $this->assertCount(0, $this->inbox($spv, 'task_assigned'));

        $this->actingAs($sales)->post(route('corrections.store', $customer), ['lat' => -6.2, 'lng' => 106.8]);
        $this->assertSame('/location-corrections', $this->inbox($spv, 'location_request')->sole()->data['url']);
        $correction = LocationCorrection::query()->withoutGlobalScopes()->sole();
        $this->actingAs($spv)->patch(route('corrections.update', $correction), ['decision' => 'approve']);
        $this->assertSame('Lokasi customer disetujui', $this->inbox($sales, 'location_decision')->sole()->data['title']);
    }

    public function test_a_whatsapp_reply_notifies_the_number_owner(): void
    {
        config(['services.whatsapp.app_secret' => 's3cret']);
        $sales = $this->sales();
        $this->inCompany('BGT', fn () => WaNumber::query()->create(['user_id' => $sales->id, 'label' => 'WA', 'display_phone' => '62811', 'phone_number_id' => '777']));
        $body = json_encode(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '777'], 'messages' => [['from' => '6281234567890', 'id' => 'wamid.1', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Mau tanya tarif']]]]]]]]]);

        $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 's3cret')], $body)->assertOk();

        $n = $this->inbox($sales, 'wa_reply')->sole();
        $this->assertStringContainsString('Mau tanya tarif', $n->data['body']);
        $this->assertSame('/wa-inbox', $n->data['url']);
    }

    // ---- Kotak masuk ----

    private function notify(User $user, string $title, string $company = 'BGT', ?string $url = '/tasks'): DatabaseNotification
    {
        $this->inCompany($company, fn () => $user->notify(new AppNotification($this->company($company)->id, 't', $title, 'isi '.$title, $url)));

        return DatabaseNotification::query()->where('notifiable_id', $user->id)->latest('created_at')->get()->firstWhere('data.title', $title);
    }

    public function test_summary_counts_unread_for_the_active_company_and_user_only(): void
    {
        $user = $this->userWith(['BGT' => [Role::Sales, 'JKT'], 'BNX' => [Role::Sales, 'JKT']]);
        $other = $this->sales();
        $this->notify($user, 'Untuk BGT 1');
        $read = $this->notify($user, 'Untuk BGT 2');
        $read->markAsRead();
        $this->notify($user, 'Untuk BNX', 'BNX');
        $this->notify($other, 'Milik orang lain');

        $this->actingAs($user)->getJson(route('notifications.summary'))->assertOk()->assertJsonPath('unread', 1)->assertJsonCount(2, 'latest')
            ->assertJsonFragment(['title' => 'Untuk BGT 1'])->assertJsonMissing(['title' => 'Untuk BNX'])->assertJsonMissing(['title' => 'Milik orang lain']);

        $this->withSession(['company_id' => $this->company('BNX')->id])->getJson(route('notifications.summary'))->assertJsonPath('unread', 1)->assertJsonFragment(['title' => 'Untuk BNX']);
    }

    public function test_open_marks_read_and_redirects_but_never_to_an_external_site(): void
    {
        $user = $this->sales();
        $ok = $this->notify($user, 'Aman', 'BGT', '/visits/5');
        $bad = $this->notify($user, 'Jahat', 'BGT', null);
        $bad->forceFill(['data' => ['company_id' => $this->company('BGT')->id, 'type' => 't', 'title' => 'Jahat', 'body' => null, 'url' => 'https://jahat.example']])->save();
        $this->actingAs($user);

        $this->get(route('notifications.open', $ok->id))->assertRedirect('/visits/5');
        $this->assertNotNull($ok->fresh()->read_at);
        $this->get(route('notifications.open', $bad->id))->assertRedirect(route('notifications.index'));
    }

    public function test_other_peoples_and_other_companys_notifications_are_unreachable(): void
    {
        $a = $this->sales();
        $b = $this->sales();
        $mine = $this->notify($a, 'Milik A');
        $theirs = $this->notify($b, 'Milik B');
        $bnx = $this->userWith(['BGT' => [Role::Sales, 'JKT'], 'BNX' => [Role::Sales, 'JKT']]);
        $inBnx = $this->notify($bnx, 'Di BNX', 'BNX');

        $this->actingAs($a)->get(route('notifications.open', $theirs->id))->assertNotFound();
        $this->post(route('notifications.read', $theirs->id))->assertNotFound();
        $this->get(route('notifications.open', 'bukan-uuid'))->assertNotFound();
        $this->actingAs($bnx)->get(route('notifications.open', $inBnx->id))->assertNotFound();   // perusahaan aktif BGT
        $this->assertNull($theirs->fresh()->read_at);
        $this->assertNull($mine->fresh()->read_at);
    }

    public function test_page_filters_mark_read_and_read_all(): void
    {
        $user = $this->sales();
        $one = $this->notify($user, 'Satu');
        $this->notify($user, 'Dua');
        $one->markAsRead();
        $this->actingAs($user);

        $this->get(route('notifications.index'))->assertOk()->assertSee('Satu')->assertSee('Dua')->assertSee('1 belum dibaca');
        $this->get(route('notifications.index', ['tab' => 'unread']))->assertSee('Dua')->assertDontSee('isi Satu');
        $this->get(route('notifications.index', ['tab' => 'x']))->assertSessionHasErrors('tab');

        $this->post(route('notifications.read-all'))->assertSessionHas('status');
        $this->assertSame(0, DatabaseNotification::query()->whereNull('read_at')->count());
    }

    public function test_bell_renders_in_the_layout_and_prune_removes_only_old_read_ones(): void
    {
        $user = $this->sales();
        $this->actingAs($user)->get(route('dashboard'))->assertSee('data-testid="bell-count"', false)->assertSee(route('notifications.summary'), false);

        $old = $this->notify($user, 'Lama');
        $old->forceFill(['read_at' => now()->subDays(90)])->save();
        $recent = $this->notify($user, 'Baru dibaca');
        $recent->markAsRead();
        $unread = $this->notify($user, 'Belum dibaca');
        DatabaseNotification::query()->whereKey($unread->id)->update(['created_at' => now()->subDays(200)]);

        $this->artisan('notifications:prune')->expectsOutputToContain('1 notifikasi dihapus.')->assertSuccessful();
        $this->assertSame(2, DatabaseNotification::query()->count());
    }

    public function test_guests_cannot_reach_notifications(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
        $this->getJson(route('notifications.summary'))->assertUnauthorized();
    }
}
