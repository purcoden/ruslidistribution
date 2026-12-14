<?php

namespace Tests\Feature\Account;

use App\Models\User;
use App\Modules\Account\Support\SignIn;
use App\Modules\Activity\Models\ActivityLog;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    private function withTwoFactor(User $user): string
    {
        $secret = app(Google2FA::class)->generateSecretKey(32);
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => ['aaaaa-11111', 'bbbbb-22222'], 'two_factor_confirmed_at' => now()])->save();

        return $secret;
    }

    private function code(string $secret): string
    {
        return app(Google2FA::class)->getCurrentOtp($secret);
    }

    public function test_an_account_locks_after_repeated_failures_from_many_addresses(): void
    {
        $this->userWith(['SHOP' => Role::Administrator], ['email' => 'target@example.com']);

        foreach (range(1, 10) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->post('/admin-panel/login', ['email' => 'target@example.com', 'password' => 'wrong']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post('/admin-panel/login', ['email' => 'target@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertStringContainsString('Too many sign-in attempts', session('errors')->first('email'));
        $this->assertGuest();
        $this->assertDatabaseHas('activity_logs', ['event' => ActivityEvent::Lockout->value, 'user_email' => 'target@example.com']);
    }

    public function test_one_address_trying_many_accounts_is_blocked(): void
    {
        config(['crm.security.login.per_ip' => 3]);
        $this->userWith(['SHOP' => Role::Administrator], ['email' => 'real@example.com']);

        foreach (range(1, 3) as $i) {
            $this->post('/admin-panel/login', ['email' => "guess{$i}@example.com", 'password' => 'wrong']);
        }

        $this->post('/admin-panel/login', ['email' => 'real@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_two_factor_users_must_enter_a_code_after_their_password(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator], ['email' => 'tfa@example.com']);
        $secret = $this->withTwoFactor($user);

        $this->post('/admin-panel/login', ['email' => 'tfa@example.com', 'password' => 'password'])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get('/admin-panel/dashboard')->assertRedirect('/admin-panel/login');

        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Enter your code');
        $this->post(route('two-factor.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('two-factor.verify'), ['code' => $this->code($secret)])->assertRedirect('/admin-panel/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('activity_logs', ['event' => ActivityEvent::Login->value, 'user_id' => $user->id]);
        $this->assertDatabaseHas('activity_logs', ['event' => ActivityEvent::TwoFactorFailed->value, 'user_id' => $user->id]);
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator], ['email' => 'tfa@example.com']);
        $secret = $this->withTwoFactor($user);
        $code = $this->code($secret);

        $this->post('/admin-panel/login', ['email' => 'tfa@example.com', 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertRedirect('/admin-panel/dashboard');
        $this->post('/admin-panel/logout');

        $this->post('/admin-panel/login', ['email' => 'tfa@example.com', 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_recovery_code_signs_in_once(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator], ['email' => 'tfa@example.com']);
        $this->withTwoFactor($user);

        $this->post('/admin-panel/login', ['email' => 'tfa@example.com', 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['recovery_code' => 'AAAAA-11111'])->assertRedirect('/admin-panel/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['bbbbb-22222'], $user->fresh()->two_factor_recovery_codes);
        $this->post('/admin-panel/logout');

        $this->post('/admin-panel/login', ['email' => 'tfa@example.com', 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['recovery_code' => 'aaaaa-11111'])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_too_many_wrong_codes_cancel_the_sign_in(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator], ['email' => 'tfa@example.com']);
        $secret = $this->withTwoFactor($user);

        $this->post('/admin-panel/login', ['email' => 'tfa@example.com', 'password' => 'password']);

        foreach (range(1, 5) as $ignored) {
            $this->post(route('two-factor.verify'), ['code' => '000000']);
        }

        $this->post(route('two-factor.verify'), ['code' => $this->code($secret)])->assertRedirect('/admin-panel/login');
        $this->assertGuest();
    }

    public function test_the_challenge_needs_a_password_first(): void
    {
        $this->get(route('two-factor.challenge'))->assertRedirect('/admin-panel/login');
        $this->post(route('two-factor.verify'), ['code' => '123456'])->assertRedirect('/admin-panel/login');
    }

    public function test_user_can_turn_two_factor_on_and_off(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator]);
        $this->actingAs($user);

        $this->post(route('account.security.two-factor.start'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post(route('account.security.two-factor.start'), ['password' => 'password'])->assertRedirect(route('account.security'));

        $page = $this->get(route('account.security'))->assertOk()->assertSee('Scan this QR code');
        $secret = str_replace(' ', '', $page->viewData('setupSecret'));

        $this->post(route('account.security.two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(route('account.security.two-factor.confirm'), ['code' => $this->code($secret)])
            ->assertRedirect(route('account.security'))
            ->assertSessionHas('recovery_codes', fn (array $codes) => count($codes) === 8);

        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->assertNotSame($secret, $user->fresh()->getRawOriginal('two_factor_secret'), 'The secret is stored encrypted.');

        $this->delete(route('account.security.two-factor.disable'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->delete(route('account.security.two-factor.disable'), ['password' => 'password'])->assertRedirect(route('account.security'));
        $this->assertFalse($user->fresh()->hasTwoFactor());
    }

    public function test_admin_can_reset_another_users_two_factor(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator]);
        $user = $this->userWith(['SHOP' => Role::Administrator], ['email' => 'lost@example.com']);
        $this->withTwoFactor($user);
        $membership = $user->membershipFor($this->company('SHOP'));

        $this->actingAs($admin)->withSession(['company_id' => $this->company('SHOP')->id])
            ->delete(route('users.two-factor.destroy', $membership))->assertRedirect(route('users.edit', $membership));

        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->assertDatabaseHas('activity_logs', ['event' => ActivityEvent::UserTwoFactorReset->value, 'user_id' => $admin->id]);
    }

    public function test_sign_ins_end_after_the_maximum_age(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator]);

        $this->actingAs($user)
            ->withSession([SignIn::STARTED_AT_KEY => now()->subHours(13)->getTimestamp()])
            ->get('/admin-panel/dashboard')
            ->assertRedirect('/admin-panel/login');

        $this->assertGuest();
        $this->assertSame(1, ActivityLog::query()->where('event', ActivityEvent::SessionExpired)->count());
    }

    public function test_signed_in_pages_are_not_cached(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator]);

        $this->actingAs($user)->get('/admin-panel/dashboard')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_signing_out_other_devices_needs_the_password(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator]);
        $this->actingAs($user);

        $this->delete(route('account.security.sessions.destroy'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->delete(route('account.security.sessions.destroy'), ['password' => 'password'])->assertRedirect(route('account.security'));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('activity_logs', ['event' => ActivityEvent::OtherSessionsSignedOut->value, 'user_id' => $user->id]);
    }
}
