<?php

namespace Tests\Feature\Organization;

use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class CompanySwitchTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    public function test_the_first_company_is_active_by_default(): void
    {
        $user = $this->userWith(['BNX' => Role::Manager, 'BGT' => Role::Manager]);

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSessionHas('company_id', $this->company('BGT')->id);
    }

    public function test_switching_changes_which_branches_are_visible(): void
    {
        $user = $this->userWith(['BGT' => Role::Manager, 'BNX' => Role::Manager]);

        $this->actingAs($user)->get('/companies')
            ->assertOk()
            ->assertSee('Medan')
            ->assertSee('Semarang');

        $this->post('/company', ['company_id' => $this->company('BNX')->id])->assertRedirect('/dashboard');

        $this->get('/companies')
            ->assertOk()
            ->assertSee('Surabaya')
            ->assertDontSee('Medan')
            ->assertDontSee('Semarang');
    }

    public function test_cannot_switch_to_a_company_without_membership(): void
    {
        $user = $this->userWith(['BGT' => Role::Manager]);

        $this->actingAs($user)
            ->post('/company', ['company_id' => $this->company('BNX')->id])
            ->assertForbidden();
    }

    public function test_cannot_switch_to_a_company_with_an_inactive_membership(): void
    {
        $user = $this->userWith(['BGT' => Role::Manager, 'BNX' => Role::Manager]);
        $user->memberships()->where('company_id', $this->company('BNX')->id)->update(['active' => false]);

        $this->actingAs($user)
            ->post('/company', ['company_id' => $this->company('BNX')->id])
            ->assertForbidden();
    }

    public function test_the_switcher_is_only_offered_to_users_with_several_companies(): void
    {
        $single = $this->userWith(['TTL' => Role::Sales]);
        $multi = $this->userWith(['BGT' => Role::Sales, 'TTL' => Role::Sales]);

        $this->actingAs($single)->get('/dashboard')->assertDontSee('name="company_id"', false);
        $this->actingAs($multi)->get('/dashboard')->assertSee('name="company_id"', false);
    }

    public function test_dashboard_shows_the_role_for_the_active_company_only(): void
    {
        $user = $this->userWith(['BGT' => Role::Manager, 'BNX' => Role::Sales]);

        $this->actingAs($user)->get('/dashboard')->assertSee('Manager Cabang');

        $this->post('/company', ['company_id' => $this->company('BNX')->id]);

        $this->get('/dashboard')->assertSee('Sales Executive')->assertDontSee('Manager Cabang');
    }
}
