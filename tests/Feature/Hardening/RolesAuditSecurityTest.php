<?php

namespace Tests\Feature\Hardening;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\Customer;
use App\Support\Enums\Role;
use App\Support\RbacDefaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\Concerns\BuildsTenants;
use Tests\Concerns\ReadsXlsx;
use Tests\TestCase;

class RolesAuditSecurityTest extends TestCase
{
    use BuildsTenants, ReadsXlsx, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    private function admin(string $company = 'BGT'): User
    {
        return $this->userWith([$company => Role::AdminGroup]);
    }

    /** @return list<string> */
    private function perms(string $role, string $company = 'BGT'): array
    {
        return $this->inCompany($company, fn () => RoleModel::query()->where('name', $role)->where('company_id', $this->company($company)->id)->first()->permissions()->pluck('name')->sort()->values()->all());
    }

    // ---- Matriks role ----

    public function test_admin_edits_a_role_and_the_change_applies_immediately_and_only_in_this_company(): void
    {
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT'], 'BNX' => [Role::Sales, 'JKT']]);
        $bnxBefore = $this->perms('sales', 'BNX');

        $this->actingAs($sales)->get(route('reports.index'))->assertOk()->assertDontSee('Unduh Excel');
        $this->actingAs($sales)->get(route('audit.index'))->assertForbidden();

        $keep = array_values(array_diff($this->perms('sales'), ['campaigns.create']));
        $this->actingAs($this->admin())->put(route('roles.update', 'sales'), ['permissions' => [...$keep, 'reports.export', 'audit_logs.view', 'bukan.izin', 'customers.hapus']])->assertSessionHas('status');

        $now = $this->perms('sales');
        $this->assertContains('reports.export', $now);
        $this->assertContains('audit_logs.view', $now);
        $this->assertNotContains('campaigns.create', $now);
        $this->assertNotContains('bukan.izin', $now);
        $this->assertNotContains('customers.hapus', $now);
        $this->assertSame($bnxBefore, $this->perms('sales', 'BNX'));

        $this->actingAs($sales->fresh())->get(route('audit.index'))->assertOk();
        $this->actingAs($sales->fresh())->get(route('campaigns.create'))->assertForbidden();
    }

    public function test_admin_group_role_is_locked_and_non_admins_cannot_edit(): void
    {
        $admin = $this->admin();
        $before = $this->perms('admin_group');

        $this->actingAs($admin)->put(route('roles.update', 'admin_group'), ['permissions' => ['dashboard.view']])->assertForbidden();
        $this->post(route('roles.reset', 'admin_group'))->assertForbidden();
        $this->put(route('roles.update', 'tidak_ada'), ['permissions' => []])->assertForbidden();
        $this->assertSame($before, $this->perms('admin_group'));

        foreach ([Role::Manager, Role::Direksi] as $role) {
            $viewer = $this->userWith(['BGT' => $role]);
            $this->actingAs($viewer)->get(route('roles.index'))->assertOk()->assertDontSee('Simpan izin');
            $this->put(route('roles.update', 'sales'), ['permissions' => ['dashboard.view']])->assertForbidden();
            $this->post(route('roles.reset', 'sales'))->assertForbidden();
        }
        $this->actingAs($this->userWith(['BGT' => [Role::Sales, 'JKT']]))->get(route('roles.index'))->assertForbidden();
    }

    public function test_reset_restores_defaults_and_everything_is_audited(): void
    {
        $this->actingAs($this->admin())->put(route('roles.update', 'supervisor'), ['permissions' => ['dashboard.view']]);
        $this->assertSame(['dashboard.view'], $this->perms('supervisor'));

        $this->post(route('roles.reset', 'supervisor'))->assertSessionHas('status');
        $expected = RbacDefaults::forRole('supervisor');
        sort($expected);
        $this->assertSame($expected, $this->perms('supervisor'));

        $actions = AuditLog::query()->withoutGlobalScopes()->where('auditable_type', RoleModel::class)->orderBy('id')->pluck('action')->all();
        $this->assertSame(['permissions_changed', 'permissions_reset'], $actions);
        $log = AuditLog::query()->withoutGlobalScopes()->where('action', 'permissions_changed')->first();
        $this->assertSame('supervisor', $log->old_values['name']);
        $this->assertSame(['dashboard.view'], $log->new_values['permissions']);
    }

    public function test_matrix_page_renders_every_module_for_the_active_company(): void
    {
        $this->actingAs($this->admin())->get(route('roles.index'))->assertOk()->assertSee('Role Admin Group terkunci')->assertSee('Sales Executive')->assertSee('Quotation')->assertSee('Kunjungan Lapangan');
    }

    // ---- Audit log ----

    public function test_audit_log_viewer_filters_exports_and_isolates_companies(): void
    {
        $admin = $this->admin();
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $this->actingAs($sales);
        $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Jejak Audit', 'owner_id' => $sales->id]));
        $other = $this->userWith(['BNX' => [Role::Sales, 'JKT']]);
        $this->actingAs($other);
        $this->inCompany('BNX', fn () => Customer::factory()->create(['name' => 'PT Rahasia BNX', 'owner_id' => $other->id]));

        $this->actingAs($admin)->get(route('audit.index'))->assertOk()->assertSeeInOrder(['Customer', '#'])->assertSee($sales->name)->assertDontSee('PT Rahasia BNX');
        $this->get(route('audit.index', ['user_id' => $sales->id, 'action' => 'created', 'type' => Customer::class]))->assertOk()->assertSee('Dibuat');
        $this->get(route('audit.index', ['user_id' => $admin->id]))->assertOk()->assertViewHas('logs', fn ($logs) => $logs->every(fn ($l) => $l->user_id === $admin->id));
        $this->get(route('audit.index', ['from' => 'x']))->assertSessionHasErrors('from');

        $res = $this->get(route('audit.export'));
        $this->assertXlsxDownload($res);
        $text = $this->xlsxText($res);
        $this->assertStringContainsString('PT Jejak Audit', $text);
        $this->assertStringNotContainsString('PT Rahasia BNX', $text);
        $this->assertSame(['Waktu', 'Pengguna', 'Aksi', 'Objek', 'ID', 'IP', 'Sebelum', 'Sesudah'], $this->xlsxTable($res, 'Waktu')[0]);
    }

    public function test_audit_log_permissions_and_immutability(): void
    {
        $this->actingAs($this->userWith(['BGT' => [Role::Sales, 'JKT']]))->get(route('audit.index'))->assertForbidden();
        $this->actingAs($this->userWith(['BGT' => Role::Direksi]))->get(route('audit.index'))->assertOk()->assertDontSee('Ekspor Excel');
        $this->get(route('audit.export'))->assertForbidden();
        $this->actingAs($this->userWith(['BGT' => Role::Manager]))->get(route('audit.export'))->assertForbidden();   // Manager hanya melihat
        $this->actingAs($this->admin())->get(route('audit.export'))->assertOk();

        $log = (new AuditLog)->forceFill(['company_id' => $this->company('BGT')->id, 'action' => 'x', 'auditable_type' => 'X', 'auditable_id' => 1]);
        $this->inCompany('BGT', fn () => $log->save());
        $this->expectException(\LogicException::class);
        $this->inCompany('BGT', fn () => $log->delete());
    }

    // ---- Keamanan ----

    public function test_security_headers_with_and_without_csp(): void
    {
        config(['crm.security.csp' => false]);
        $this->get('/login')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeader('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()')->assertHeaderMissing('Content-Security-Policy');

        config(['crm.security.csp' => true]);
        $csp = $this->get('/login')->headers->get('Content-Security-Policy');
        foreach (["default-src 'self'", "script-src 'self' 'unsafe-eval'", "object-src 'none'", "frame-ancestors 'none'", "form-action 'self'", "base-uri 'self'"] as $directive) {
            $this->assertStringContainsString($directive, $csp);
        }
        $this->assertStringNotContainsString("'unsafe-inline'", explode('style-src', $csp)[0]);   // skrip inline tidak diizinkan
    }

    public function test_no_view_uses_inline_scripts_or_event_handlers_that_the_csp_would_block(): void
    {
        $offenders = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $src = file_get_contents($file->getPathname());

            if (preg_match('/\son(click|submit|change|load|error|input|focus)\s*=|<script(?![^>]*\bsrc=)[^>]*>(?!\s*<\/script>)|javascript:/i', $src)) {
                $offenders[] = str_replace(resource_path('views/'), '', $file->getPathname());
            }
        }

        $this->assertSame([], $offenders);
    }

    public function test_doctor_command_reports_and_fails_on_unsafe_production_config(): void
    {
        config(['session.driver' => 'database']);
        $this->artisan('crm:doctor')->assertSuccessful();

        config(['app.key' => '']);
        $this->artisan('crm:doctor')->assertFailed();
    }

    public function test_session_of_other_devices_ends_after_a_password_change(): void
    {
        $user = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $this->actingAs($user)->withSession(['password_hash_web' => $user->getAuthPassword()]);
        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers());

        $this->put(route('account.password.update'), ['current_password' => 'password', 'password' => 'Sandi-Baru-Kuat-2026', 'password_confirmation' => 'Sandi-Baru-Kuat-2026'])->assertRedirect(route('dashboard'));

        // Sesi lama (hash lama di sesi) ditolak middleware AuthenticateSession.
        $this->flushSession();
        $this->actingAs($user->fresh())->withSession(['password_hash_web' => 'hash-lama'])->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_opener_policy_is_only_sent_where_browsers_honour_it(): void
    {
        $this->get('https://erp-binagroup.test/login')->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $this->get('http://erp-binagroup.test/login')->assertHeaderMissing('Cross-Origin-Opener-Policy');
    }
}
