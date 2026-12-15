<?php

namespace Tests\Feature\Activity;

use App\Modules\Activity\Models\ActivityLog;
use App\Modules\Organization\Models\CompanyUser;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    private function last(ActivityEvent $event): ActivityLog
    {
        return ActivityLog::query()->where('event', $event)->latest('id')->firstOrFail();
    }

    public function test_sign_in_failure_and_sign_out_are_logged_with_user_email_and_ip(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator], ['email' => 'rina@example.test', 'name' => 'Rina']);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->post(route('login.store'), ['email' => 'rina@example.test', 'password' => 'wrong-password']);

        $failed = $this->last(ActivityEvent::LoginFailed);
        $this->assertSame($user->id, $failed->user_id);
        $this->assertSame('rina@example.test', $failed->user_email);
        $this->assertSame('203.0.113.9', $failed->ip_address);
        $this->assertStringContainsString('incorrect password', $failed->description);

        $this->post(route('login.store'), ['email' => 'nobody@example.test', 'password' => 'whatever-123']);
        $this->assertStringContainsString('no account uses this email', $this->last(ActivityEvent::LoginFailed)->description);

        $this->post(route('login.store'), ['email' => 'rina@example.test', 'password' => 'password'])->assertRedirect(route('dashboard'));
        $login = $this->last(ActivityEvent::Login);
        $this->assertSame(['Rina', 'rina@example.test'], [$login->user_name, $login->user_email]);
        $this->assertNotNull($user->fresh()->last_login_at);

        $this->post(route('logout'));
        $this->assertSame($user->id, $this->last(ActivityEvent::Logout)->user_id);
    }

    public function test_user_changes_are_described_in_plain_words(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator], ['name' => 'Admin']);
        $this->customRole('SHOP', 'Cashier', ['dashboard.view']);
        $budi = $this->userWith(['SHOP' => 'custom_cashier'], ['name' => 'Budi', 'email' => 'budi@example.test']);
        $membership = CompanyUser::query()->where('user_id', $budi->id)->where('company_id', $this->company('SHOP')->id)->firstOrFail();

        $this->actingAs($admin)->put(route('users.update', $membership), [
            'name' => 'Budi Santoso', 'role' => Role::Administrator->value, 'active' => '1',
        ])->assertRedirect(route('users.index'));

        $log = $this->last(ActivityEvent::UserUpdated);
        $this->assertSame($this->company('SHOP')->id, $log->company_id);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertStringContainsString('name ‘Budi’ → ‘Budi Santoso’', $log->description);
        $this->assertStringContainsString('role Cashier → Administrator', $log->description);
    }

    public function test_rejected_and_forbidden_requests_are_caught_by_the_safety_net(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator]);
        $this->customRole('SHOP', 'Viewer', ['dashboard.view']);
        $viewer = $this->userWith(['SHOP' => 'custom_viewer']);

        $this->actingAs($admin)->post('/admin-panel/roles', ['label' => 'Administrator'])->assertSessionHasErrors('label');
        $this->assertStringContainsString('Tried to create a role but it was rejected', $this->last(ActivityEvent::Rejected)->description);

        $this->actingAs($viewer)->get('/admin-panel/users')->assertForbidden();
        $denied = $this->last(ActivityEvent::AccessDenied);
        $this->assertSame($viewer->id, $denied->user_id);
        $this->assertSame('/admin-panel/users', $denied->url);
    }

    public function test_the_log_page_shows_only_this_company_and_needs_permission(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]);
        $this->customRole('SHOP', 'Viewer', ['dashboard.view']);
        $viewer = $this->userWith(['SHOP' => 'custom_viewer']);

        ActivityLog::query()->create(['company_id' => $this->company('SHOP')->id, 'event' => ActivityEvent::CompanyUpdated, 'description' => 'Shop change', 'user_email' => 'a@example.test']);
        ActivityLog::query()->create(['company_id' => $this->company('FOOD')->id, 'event' => ActivityEvent::CompanyUpdated, 'description' => 'Food change', 'user_email' => 'a@example.test']);

        $this->actingAs($admin)->get('/admin-panel/activity')->assertOk()->assertSee('Shop change')->assertDontSee('Food change');
        $this->get('/admin-panel/activity?q=nothing-matches')->assertOk()->assertSee('No activity found');
        $this->get('/admin-panel/activity/export')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->actingAs($viewer)->get('/admin-panel/activity')->assertForbidden();
    }

    public function test_entries_cannot_be_edited(): void
    {
        $log = ActivityLog::query()->create(['event' => ActivityEvent::Login, 'description' => 'Signed in.']);

        $this->expectException(\LogicException::class);
        $log->update(['description' => 'Changed']);
    }
}
