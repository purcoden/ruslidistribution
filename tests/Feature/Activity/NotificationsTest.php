<?php

namespace Tests\Feature\Activity;

use App\Models\User;
use App\Modules\Organization\Models\CompanyUser;
use App\Notifications\SystemNotification;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    public function test_other_administrators_and_the_new_user_are_notified_but_not_the_actor(): void
    {
        $actor = $this->userWith(['SHOP' => Role::Administrator], ['name' => 'Actor']);
        $other = $this->userWith(['SHOP' => Role::Administrator]);
        $outsider = $this->userWith(['FOOD' => Role::Administrator]);

        $this->actingAs($actor)->post('/admin-panel/users', [
            'name' => 'Budi', 'email' => 'budi@example.test', 'role' => Role::Administrator->value, 'companies' => [$this->company('SHOP')->id],
        ])->assertRedirect('/admin-panel/users');

        $budi = User::query()->where('email', 'budi@example.test')->firstOrFail();

        $this->assertSame(0, $actor->notifications()->count());
        $this->assertSame(0, $outsider->notifications()->count());
        $this->assertSame('New user added', $other->notifications()->first()->data['title']);
        $this->assertStringContainsString('Actor added Budi', $other->notifications()->first()->data['body']);
        $this->assertSame('Welcome to ANA Shop', $budi->notifications()->first()->data['title']);
    }

    public function test_a_role_change_notifies_the_user(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator]);
        $this->customRole('SHOP', 'Cashier', ['dashboard.view']);
        $budi = $this->userWith(['SHOP' => 'custom_cashier']);
        $membership = CompanyUser::query()->where('user_id', $budi->id)->firstOrFail();

        $this->actingAs($admin)->put(route('users.update', $membership), ['name' => $budi->name, 'role' => Role::Administrator->value, 'active' => '1']);

        $this->assertSame('Your role has changed', $budi->notifications()->first()->data['title']);
    }

    public function test_bell_feed_open_and_mark_all_as_read(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]);
        $user->notify(new SystemNotification('First', 'Body one', 'user', route('users.index'), $this->company('FOOD')->id));
        $user->notify(new SystemNotification('Second', 'Body two', 'security'));

        $this->actingAs($user)->get('/admin-panel/dashboard')->assertSee('data-unread="2"', false);

        $feed = $this->getJson('/admin-panel/notifications/feed')->assertOk()->assertJsonPath('unread', 2)->json('items');
        $first = collect($feed)->firstWhere('title', 'First');
        $this->assertSame('ANA Food', $first['company']);

        // Opening a notification marks it read and switches to its company.
        $this->get($first['url'])->assertRedirect(route('users.index'));
        $this->assertSame($this->company('FOOD')->id, session('company_id'));
        $this->assertSame(1, $user->unreadNotifications()->count());

        $this->postJson('/admin-panel/notifications/read-all')->assertOk()->assertJsonPath('unread', 0);
        $this->assertSame(0, $user->unreadNotifications()->count());
        $this->get('/admin-panel/notifications')->assertOk()->assertSee('Second');
    }

    public function test_users_cannot_open_someone_elses_notification(): void
    {
        $owner = $this->userWith(['SHOP' => Role::Administrator]);
        $intruder = $this->userWith(['SHOP' => Role::Administrator]);
        $owner->notify(new SystemNotification('Private', 'Body'));

        $this->actingAs($intruder)->get(route('notifications.open', $owner->notifications()->first()->id))->assertNotFound();
    }

    public function test_sign_in_from_a_new_ip_raises_a_security_notification(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator], ['email' => 'rina@example.test']);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])->post(route('login.store'), ['email' => 'rina@example.test', 'password' => 'password']);
        $this->post(route('logout'));
        $this->assertSame(0, $user->notifications()->count(), 'The very first sign-in is not "new".');

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.2'])->post(route('login.store'), ['email' => 'rina@example.test', 'password' => 'password']);
        $this->assertSame('New sign-in to your account', $user->notifications()->first()->data['title']);
    }
}
