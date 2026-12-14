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
        $user = $this->userWith(['FURN' => Role::Administrator, 'SHOP' => Role::Administrator]);

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSessionHas('company_id', $this->company('SHOP')->id);
    }

    public function test_switching_changes_the_active_company(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]);

        $this->actingAs($user)->post('/company', ['company_id' => $this->company('FOOD')->id])
            ->assertRedirect('/dashboard')
            ->assertSessionHas('company_id', $this->company('FOOD')->id);

        $this->get('/companies')->assertOk()->assertSee('Profil ANA Food');
    }

    public function test_cannot_switch_to_a_company_without_membership(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator]);

        $this->actingAs($user)
            ->post('/company', ['company_id' => $this->company('FOOD')->id])
            ->assertForbidden();
    }

    public function test_cannot_switch_to_a_company_with_an_inactive_membership(): void
    {
        $user = $this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]);
        $user->memberships()->where('company_id', $this->company('FOOD')->id)->update(['active' => false]);

        $this->actingAs($user)
            ->post('/company', ['company_id' => $this->company('FOOD')->id])
            ->assertForbidden();
    }

    public function test_the_switcher_is_only_offered_to_users_with_several_companies(): void
    {
        $single = $this->userWith(['FURN' => Role::Administrator]);
        $multi = $this->userWith(['SHOP' => Role::Administrator, 'FURN' => Role::Administrator]);

        $this->actingAs($single)->get('/dashboard')->assertDontSee('name="company_id"', false);
        $this->actingAs($multi)->get('/dashboard')->assertSee('name="company_id"', false);
    }

    public function test_permissions_follow_the_role_of_the_active_company(): void
    {
        $this->customRole('FOOD', 'Staff', ['dashboard.view']);
        $user = $this->userWith(['SHOP' => Role::Administrator, 'FOOD' => 'custom_staff']);

        $this->actingAs($user)->get('/users')->assertOk();
        $this->get('/dashboard')->assertSee('Administrator');

        $this->post('/company', ['company_id' => $this->company('FOOD')->id]);

        $this->get('/users')->assertForbidden();
        $this->get('/dashboard')->assertOk()->assertSee('Staff')->assertDontSee('Pengguna aktif');
    }
}
