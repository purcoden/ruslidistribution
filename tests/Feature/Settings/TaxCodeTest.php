<?php

namespace Tests\Feature\Settings;

use App\Modules\Activity\Models\ActivityLog;
use App\Modules\Organization\Models\Company;
use App\Modules\Settings\Models\TaxCode;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class TaxCodeTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    private function taxCode(string $company, string $code): TaxCode
    {
        return $this->company($company)->taxCodes()->where('code', $code)->firstOrFail();
    }

    public function test_every_company_starts_with_gst_and_gst_free(): void
    {
        foreach (['SHOP', 'FOOD', 'FURN'] as $code) {
            $this->assertSame(['FRE' => '0.00', 'GST' => '10.00'], $this->company($code)->taxCodes()->orderBy('code')->pluck('rate', 'code')->all());
        }

        $new = Company::query()->create(['code' => 'TEST', 'name' => 'Test Co']);
        $this->assertSame(2, $new->taxCodes()->count());
    }

    public function test_admin_adds_a_tax_code_to_the_active_company(): void
    {
        $this->actingAs($this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]));

        $this->get('/admin-panel/settings/tax-codes')->assertOk()->assertSee('GST-free')->assertSee('10%');
        $this->get('/admin-panel/settings/tax-codes/create')->assertOk();

        $this->post(route('settings.tax-codes.store'), ['code' => ' gst-imp ', 'name' => 'GST on imports', 'rate' => '10'])
            ->assertRedirect(route('settings.tax-codes.index'))
            ->assertSessionHasNoErrors();

        $added = $this->taxCode('SHOP', 'GST-IMP');
        $this->assertTrue($added->active);
        $this->assertSame('10%', $added->rateLabel());
        $this->assertFalse($this->company('FOOD')->taxCodes()->where('code', 'GST-IMP')->exists());

        $log = ActivityLog::query()->where('event', ActivityEvent::TaxCodeCreated)->latest('id')->firstOrFail();
        $this->assertSame('Added tax code GST-IMP (GST on imports, 10%) to ANA Shop.', $log->description);
    }

    public function test_tax_codes_are_validated(): void
    {
        $this->actingAs($this->userWith(['SHOP' => Role::Administrator]));

        $this->post(route('settings.tax-codes.store'), ['code' => 'gst', 'name' => 'Duplicate', 'rate' => '10'])->assertSessionHasErrors('code');
        $this->post(route('settings.tax-codes.store'), ['code' => 'X', 'name' => 'Too short', 'rate' => '10'])->assertSessionHasErrors('code');
        $this->post(route('settings.tax-codes.store'), ['code' => 'HIGH', 'name' => 'Too high', 'rate' => '120'])->assertSessionHasErrors('rate');
        $this->post(route('settings.tax-codes.store'), ['code' => 'FINE', 'name' => 'Too precise', 'rate' => '10.555'])->assertSessionHasErrors('rate');
        $this->post(route('settings.tax-codes.store'), ['code' => 'NEG', 'name' => 'Negative', 'rate' => '-1'])->assertSessionHasErrors('rate');
        $this->post(route('settings.tax-codes.store'), ['code' => 'NONAME', 'name' => '', 'rate' => '0'])->assertSessionHasErrors('name');

        $this->assertSame(2, $this->company('SHOP')->taxCodes()->count());
    }

    public function test_admin_renames_and_deactivates_a_tax_code(): void
    {
        $this->actingAs($this->userWith(['SHOP' => Role::Administrator]));
        $free = $this->taxCode('SHOP', 'FRE');

        $this->get(route('settings.tax-codes.edit', $free))->assertOk()->assertSee('Edit FRE');

        $this->put(route('settings.tax-codes.update', $free), ['code' => 'FRE', 'name' => 'GST-free sales', 'rate' => '0', 'active' => '0'])
            ->assertRedirect(route('settings.tax-codes.index'))
            ->assertSessionHasNoErrors();

        $free->refresh();
        $this->assertSame('GST-free sales', $free->name);
        $this->assertFalse($free->active);

        $log = ActivityLog::query()->where('event', ActivityEvent::TaxCodeUpdated)->latest('id')->firstOrFail();
        $this->assertSame('Updated tax code FRE of ANA Shop: name ‘GST-free’ → ‘GST-free sales’; active ‘yes’ → ‘no’.', $log->description);
    }

    public function test_saving_without_changes_is_logged_as_such(): void
    {
        $this->actingAs($this->userWith(['SHOP' => Role::Administrator]));
        $gst = $this->taxCode('SHOP', 'GST');

        $this->put(route('settings.tax-codes.update', $gst), ['code' => 'GST', 'name' => 'GST', 'rate' => '10', 'active' => '1'])->assertSessionHasNoErrors();

        $log = ActivityLog::query()->where('event', ActivityEvent::TaxCodeUpdated)->latest('id')->firstOrFail();
        $this->assertSame('Saved tax code GST of ANA Shop with no changes.', $log->description);
    }

    public function test_tax_codes_of_another_company_are_not_found(): void
    {
        $this->actingAs($this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]));
        $foodGst = $this->taxCode('FOOD', 'GST');

        $this->get(route('settings.tax-codes.edit', $foodGst))->assertNotFound();
        $this->put(route('settings.tax-codes.update', $foodGst), ['code' => 'GST', 'name' => 'Hijacked', 'rate' => '0', 'active' => '1'])->assertNotFound();
        $this->assertSame('GST', $foodGst->refresh()->name);
    }

    public function test_viewer_sees_tax_codes_but_cannot_change_them(): void
    {
        $this->customRole('SHOP', 'Viewer', ['companies.view']);
        $this->actingAs($this->userWith(['SHOP' => 'custom_viewer']));
        $gst = $this->taxCode('SHOP', 'GST');

        $this->get('/admin-panel/settings/tax-codes')->assertOk()->assertSee('GST-free')->assertDontSee('Add tax code');
        $this->get(route('settings.tax-codes.create'))->assertForbidden();
        $this->post(route('settings.tax-codes.store'), ['code' => 'NEW', 'name' => 'New', 'rate' => '5'])->assertForbidden();
        $this->get(route('settings.tax-codes.edit', $gst))->assertForbidden();
        $this->put(route('settings.tax-codes.update', $gst), ['code' => 'GST', 'name' => 'GST', 'rate' => '5', 'active' => '1'])->assertForbidden();
    }
}
