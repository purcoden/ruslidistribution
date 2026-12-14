<?php

namespace Tests\Feature\Audit;

use App\Models\User;
use App\Modules\Audit\Models\ActivityLog;
use App\Modules\Customers\Models\Customer;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;
use Tests\Concerns\BuildsTenants;
use Tests\Concerns\ReadsXlsx;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use BuildsTenants, ReadsXlsx, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        Storage::fake('local');
    }

    private function sales(string $company = 'BGT'): User
    {
        return $this->userWith([$company => [Role::Sales, 'JKT']]);
    }

    private function admin(): User
    {
        return $this->userWith(['BGT' => Role::AdminGroup]);
    }

    /** @return Collection<int, ActivityLog> */
    private function logs(?string $event = null)
    {
        return ActivityLog::query()->orderBy('id')->get()->filter(fn ($l) => $event === null || $l->event === $event)->values();
    }

    public function test_login_logout_and_failed_login_are_recorded_without_secrets(): void
    {
        $user = $this->sales();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'salah-sekali'])->assertSessionHasErrors('email');
        $failed = $this->logs('login_failed')->sole();
        $this->assertNull($failed->user_id);
        $this->assertSame($user->email, $failed->meta['email']);
        $this->assertStringNotContainsString('salah-sekali', json_encode($failed->toArray()));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $login = $this->logs('login')->sole();
        $this->assertSame($user->id, $login->user_id);
        $this->assertSame('Masuk ke sistem', $login->label);
        $this->assertNotNull($login->ip);

        $this->post(route('logout'));
        $this->assertSame($user->id, $this->logs('logout')->sole()->user_id);
    }

    public function test_repeated_failures_are_logged_as_blocked(): void
    {
        $user = $this->sales();

        foreach (range(1, 6) as $i) {
            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'salah'.$i]);
        }

        $this->assertSame(5, $this->logs('login_failed')->count());
        $this->assertSame(1, $this->logs('login_blocked')->count());
    }

    public function test_write_requests_are_logged_with_label_status_params_and_field_names_only(): void
    {
        $sales = $this->sales();
        $this->actingAs($sales)->post(route('customers.store'), ['entity_type' => 'company', 'name' => 'PT Rahasia Besar', 'npwp' => '123456789012345'])->assertRedirect();

        $log = $this->logs('action')->sole();
        $this->assertSame($sales->id, $log->user_id);
        $this->assertSame($this->company('BGT')->id, $log->company_id);
        $this->assertSame('Menambah customer', $log->label);
        $this->assertSame('customers.store', $log->route);
        $this->assertSame('POST', $log->method);
        $this->assertSame('/customers', $log->path);
        $this->assertSame(302, $log->status);
        $this->assertContains('name', $log->meta['fields']);
        $this->assertStringNotContainsString('PT Rahasia Besar', json_encode($log->toArray()));
        $this->assertStringNotContainsString('123456789012345', json_encode($log->toArray()));
    }

    public function test_route_ids_are_recorded_and_files_by_field_name_only(): void
    {
        $sales = $this->sales();
        $customer = $this->inCompany('BGT', fn () => Customer::factory()->create(['owner_id' => $sales->id]));
        $path = tempnam(sys_get_temp_dir(), 'd');
        file_put_contents($path, "%PDF-1.4\n%%EOF");

        $this->actingAs($sales)->post(route('documents.store', $customer), ['category' => 'npwp', 'file' => new UploadedFile($path, 'rahasia-sekali.pdf', 'application/pdf', null, true)]);

        $log = $this->logs('action')->sole();
        $this->assertSame('Mengunggah dokumen', $log->label);
        $this->assertSame($customer->id, $log->meta['params']['customer']);
        $this->assertSame(['file'], $log->meta['files']);
        $this->assertStringNotContainsString('rahasia-sekali', json_encode($log->toArray()));
    }

    public function test_passwords_and_tokens_never_reach_the_log(): void
    {
        $user = $this->sales();
        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers());

        $this->actingAs($user)->put(route('account.password.update'), ['current_password' => 'password', 'password' => 'Sandi-Baru-Kuat-2026', 'password_confirmation' => 'Sandi-Baru-Kuat-2026']);

        $log = $this->logs('action')->sole();
        $this->assertSame('Ganti kata sandi sendiri', $log->label);
        $dump = json_encode($log->toArray());
        foreach (['Sandi-Baru-Kuat-2026', 'current_password', 'password_confirmation', '_token', '_method'] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }
    }

    public function test_validation_failures_are_marked_failed_and_reads_are_not_logged(): void
    {
        $sales = $this->sales();

        $this->actingAs($sales)->get(route('dashboard'))->assertOk();
        $this->get(route('customers.index'))->assertOk();
        $this->assertCount(0, $this->logs());

        $this->post(route('customers.store'), ['name' => ''])->assertSessionHasErrors();
        $log = $this->logs()->sole();
        $this->assertSame('failed', $log->event);
        $this->assertStringContainsString('(gagal)', $log->label);
    }

    public function test_downloads_and_forbidden_attempts_are_logged(): void
    {
        $admin = $this->admin();
        $sales = $this->sales();

        $this->actingAs($admin)->get(route('reports.export', ['report' => 'sources', 'from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk();
        $this->assertSame('Mengunduh laporan Excel', $this->logs('download')->sole()->label);

        $this->actingAs($sales)->get(route('users.index'))->assertForbidden();
        $forbidden = $this->logs('forbidden')->sole();
        $this->assertSame($sales->id, $forbidden->user_id);
        $this->assertStringContainsString('users.index', $forbidden->label);
        $this->assertSame(403, $forbidden->status);
    }

    public function test_noisy_routes_are_ignored(): void
    {
        $sales = $this->sales();
        $this->actingAs($sales)->post(route('notifications.read-all'));
        $this->assertSame('notifications.read-all', $this->logs()->sole()->route);

        ActivityLog::query()->delete();
        $this->getJson(route('notifications.summary'))->assertOk();
        $this->assertCount(0, $this->logs());
    }

    public function test_guests_requests_are_not_logged_by_the_middleware_and_logs_are_immutable(): void
    {
        $this->post(route('company.switch'), ['company_id' => 1])->assertRedirect(route('login'));
        $this->assertCount(0, $this->logs());

        $log = ActivityLog::query()->create(['event' => 'action', 'label' => 'x']);
        $this->expectException(\LogicException::class);
        $log->update(['label' => 'diubah']);
    }

    // ---- Penampil ----

    public function test_viewer_filters_scopes_by_company_and_links_login_events_of_members(): void
    {
        $admin = $this->admin();
        $sales = $this->sales();
        $other = $this->sales('BNX');
        $this->post(route('login.store'), ['email' => $sales->email, 'password' => 'password']);
        $this->post(route('logout'));
        $this->actingAs($sales)->post(route('customers.store'), ['entity_type' => 'company', 'name' => 'PT Milik BGT']);
        $this->actingAs($other)->post(route('customers.store'), ['entity_type' => 'company', 'name' => 'PT Milik BNX']);
        $this->post(route('login.store'), ['email' => 'orang-asing@luar.test', 'password' => 'x']);

        $this->actingAs($admin)->get(route('activity.index'))->assertOk()->assertSee('Menambah customer')->assertSee('Masuk ke sistem')->assertSee($sales->name)
            ->assertDontSee($other->name)->assertDontSee('orang-asing@luar.test');
        $this->get(route('activity.index', ['user_id' => $sales->id]))->assertSee('Menambah customer');
        $this->get(route('activity.index', ['event' => 'logout']))->assertSee('Keluar dari sistem')->assertDontSee('Menambah customer');
        $this->get(route('activity.index', ['q' => 'Menambah']))->assertSee('Menambah customer')->assertDontSee('Keluar dari sistem');
        $this->get(route('activity.index', ['event' => 'ngawur']))->assertSessionHasErrors('event');
    }

    public function test_viewer_and_export_permissions_and_xlsx_content(): void
    {
        $admin = $this->admin();
        $sales = $this->sales();
        $this->actingAs($sales)->post(route('customers.store'), ['entity_type' => 'company', 'name' => 'PT Baru']);

        $this->actingAs($sales)->get(route('activity.index'))->assertForbidden();
        $this->actingAs($this->userWith(['BGT' => Role::Direksi]))->get(route('activity.index'))->assertOk()->assertDontSee('Ekspor Excel');
        $this->get(route('activity.export'))->assertForbidden();
        $this->actingAs($this->userWith(['BGT' => Role::Manager]))->get(route('activity.export'))->assertForbidden();

        $res = $this->actingAs($admin)->get(route('activity.export'));
        $this->assertXlsxDownload($res);
        $this->assertSame(['Waktu', 'Pengguna', 'Kejadian', 'Aktivitas'], array_slice($this->xlsxTable($res, 'Waktu')[0], 0, 4));
        $this->assertStringContainsString('Menambah customer', $this->xlsxText($res));
    }

    public function test_users_page_links_to_each_persons_activity_and_prune_removes_only_old_logs(): void
    {
        $admin = $this->admin();
        $sales = $this->sales();

        $this->actingAs($admin)->get(route('users.index'))->assertSee(route('activity.index', ['user_id' => $sales->id]), false);

        ActivityLog::query()->create(['event' => 'action', 'label' => 'lama', 'created_at' => now()->subDays(400)]);
        ActivityLog::query()->create(['event' => 'action', 'label' => 'baru']);
        $this->artisan('activity:prune')->expectsOutputToContain('1 log aktivitas dibuang.')->assertSuccessful();
        $this->assertSame(['baru'], ActivityLog::query()->pluck('label')->all());
    }

    public function test_user_filters_never_list_people_from_other_companies(): void
    {
        $admin = $this->admin();
        $foreign = $this->sales('BNX');
        $this->actingAs($admin);

        foreach (['activity.index', 'audit.index', 'wa-numbers.index'] as $route) {
            $this->get(route($route))->assertOk()->assertDontSee($foreign->name);
        }
    }
}
