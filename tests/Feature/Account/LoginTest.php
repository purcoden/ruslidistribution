<?php

namespace Tests\Feature\Account;

use App\Models\User;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/admin-panel/dashboard')->assertRedirect('/admin-panel/login');
        $this->get('/admin-panel')->assertRedirect('/admin-panel/login');
    }

    public function test_login_page_renders(): void
    {
        $this->get('/admin-panel/login')->assertOk()->assertSee('Sign in to your account');
    }

    public function test_user_can_log_in_and_reach_the_dashboard(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator], ['email' => 'sales@example.com']);

        $this->post('/admin-panel/login', ['email' => 'sales@example.com', 'password' => 'password'])
            ->assertRedirect('/admin-panel/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->get('/admin-panel/dashboard')->assertOk()->assertSee('ANA Shop');
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->userWith(['SHOP' => Role::Administrator], ['email' => 'sales@example.com']);

        $this->from('/admin-panel/login')
            ->post('/admin-panel/login', ['email' => 'sales@example.com', 'password' => 'salah'])
            ->assertRedirect('/admin-panel/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_inactive_users_cannot_log_in(): void
    {
        $this->userWith(['SHOP' => Role::Administrator], ['email' => 'off@example.com', 'active' => false]);

        $this->post('/admin-panel/login', ['email' => 'off@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_user_without_any_company_is_signed_out(): void
    {
        User::factory()->create(['email' => 'orphan@example.com']);

        $this->post('/admin-panel/login', ['email' => 'orphan@example.com', 'password' => 'password']);
        $this->get('/admin-panel/dashboard')->assertRedirect('/admin-panel/login');

        $this->assertGuest();
    }

    public function test_login_is_throttled_after_five_failures(): void
    {
        $this->userWith(['SHOP' => Role::Administrator], ['email' => 'sales@example.com']);

        foreach (range(1, 5) as $ignored) {
            $this->post('/admin-panel/login', ['email' => 'sales@example.com', 'password' => 'salah']);
        }

        $this->post('/admin-panel/login', ['email' => 'sales@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertStringContainsString('Too many sign-in attempts', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_logout_ends_the_session(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator]);

        $this->actingAs($user)->post('/admin-panel/logout')->assertRedirect('/admin-panel/login');

        $this->assertGuest();
    }

    public function test_responses_carry_security_headers(): void
    {
        $this->get('/admin-panel/login')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
