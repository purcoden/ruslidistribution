<?php

namespace Tests\Feature\Settings;

use App\Modules\Activity\Models\ActivityLog;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class CompanySettingsTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private const DETAILS = [
        'name' => 'ANA Shop Hornsby',
        'legal_name' => 'ANA Shop Pty Ltd',
        'abn' => '51 824 753 556',
        'phone' => '+61 2 9000 0000',
        'email' => 'Shop@Example.com',
        'address_line' => '1 Example Street',
        'suburb' => 'Hornsby',
        'state' => 'NSW',
        'postcode' => '2077',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    public function test_companies_start_registered_for_gst_and_food_quotes_ex_gst(): void
    {
        $this->assertTrue($this->company('SHOP')->gst_registered);
        $this->assertTrue($this->company('SHOP')->prices_include_gst);
        $this->assertTrue($this->company('FURN')->prices_include_gst);
        $this->assertFalse($this->company('FOOD')->prices_include_gst);
    }

    public function test_settings_open_on_the_company_page(): void
    {
        $this->actingAs($this->userWith(['SHOP' => Role::Administrator]))
            ->get('/admin-panel/settings')->assertRedirect('/admin-panel/settings/company');

        $this->get('/admin-panel/settings/company')->assertOk()
            ->assertSee('Business details')
            ->assertSee('Registered for GST')
            ->assertSee('Add the ABN under Business details');
    }

    public function test_admin_saves_business_details_of_the_active_company_only(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]);
        $otherAdmin = $this->userWith(['SHOP' => Role::Administrator]);

        $this->actingAs($admin)->put(route('settings.company.details'), self::DETAILS)
            ->assertRedirect(route('settings.company'))
            ->assertSessionHasNoErrors();

        $shop = $this->company('SHOP');
        $this->assertSame('ANA Shop Hornsby', $shop->name);
        $this->assertSame('51824753556', $shop->abn);
        $this->assertSame('51 824 753 556', $shop->formattedAbn());
        $this->assertSame('shop@example.com', $shop->email);
        $this->assertSame(['1 Example Street', 'Hornsby NSW 2077'], $shop->addressLines());
        $this->assertNull($this->company('FOOD')->abn);
        $this->assertSame('ANA Food', $this->company('FOOD')->name);

        $log = ActivityLog::query()->where('event', ActivityEvent::CompanyUpdated)->latest('id')->firstOrFail();
        $this->assertStringContainsString('ABN ‘—’ → ‘51 824 753 556’', $log->description);
        $this->assertSame(1, $otherAdmin->notifications()->count());

        $this->get('/admin-panel/settings/company')->assertDontSee('Add the ABN under Business details');
    }

    public function test_business_details_are_validated(): void
    {
        $this->actingAs($this->userWith(['SHOP' => Role::Administrator]))
            ->put(route('settings.company.details'), [...self::DETAILS, 'name' => '', 'abn' => '51 824 753 557', 'phone' => 'call me', 'email' => 'not-an-email', 'state' => 'XX', 'postcode' => '207'])
            ->assertSessionHasErrors(['name', 'abn', 'phone', 'email', 'state', 'postcode']);

        $this->assertNull($this->company('SHOP')->abn);
    }

    public function test_empty_optional_details_are_stored_as_null(): void
    {
        $this->actingAs($this->userWith(['SHOP' => Role::Administrator]))
            ->put(route('settings.company.details'), ['name' => 'ANA Shop', 'legal_name' => '  ', 'abn' => '', 'state' => ''])
            ->assertSessionHasNoErrors();

        $shop = $this->company('SHOP');
        $this->assertNull($shop->legal_name);
        $this->assertNull($shop->abn);
        $this->assertNull($shop->state);
    }

    public function test_admin_turns_gst_registration_off(): void
    {
        $this->actingAs($this->userWith(['SHOP' => Role::Administrator]))
            ->put(route('settings.company.gst'), ['gst_registered' => '0', 'prices_include_gst' => '1'])
            ->assertRedirect(route('settings.company'))
            ->assertSessionHasNoErrors();

        $this->assertFalse($this->company('SHOP')->gst_registered);
        $this->assertTrue($this->company('SHOP')->prices_include_gst);

        $log = ActivityLog::query()->where('event', ActivityEvent::CompanyUpdated)->latest('id')->firstOrFail();
        $this->assertStringContainsString('registered for GST ‘yes’ → ‘no’', $log->description);

        $this->get('/admin-panel/settings/tax-codes')->assertSee("isn't registered for GST", false);
    }

    public function test_viewer_sees_settings_but_cannot_change_them(): void
    {
        $this->customRole('SHOP', 'Viewer', ['companies.view']);
        $this->actingAs($this->userWith(['SHOP' => 'custom_viewer']));

        $this->get('/admin-panel/settings/company')->assertOk()->assertDontSee('Save details')->assertDontSee('Save GST settings');
        $this->put(route('settings.company.details'), self::DETAILS)->assertForbidden();
        $this->put(route('settings.company.gst'), ['gst_registered' => '0', 'prices_include_gst' => '0'])->assertForbidden();
        $this->assertTrue($this->company('SHOP')->gst_registered);
    }

    public function test_users_without_company_access_cannot_open_settings(): void
    {
        $this->customRole('SHOP', 'Cashier', ['dashboard.view']);
        $this->actingAs($this->userWith(['SHOP' => 'custom_cashier']));

        $this->get('/admin-panel/settings/company')->assertForbidden();
        $this->get('/admin-panel/settings/tax-codes')->assertForbidden();
        $this->get('/admin-panel/dashboard')->assertOk()->assertDontSee('/admin-panel/settings/company');
    }
}
