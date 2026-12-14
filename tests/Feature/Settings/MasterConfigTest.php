<?php

namespace Tests\Feature\Settings;

use App\Modules\Settings\Models\MasterCurrency;
use App\Modules\Settings\Models\MasterUnit;
use App\Support\Currency;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class MasterConfigTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
    }

    private function admin()
    {
        return $this->userWith(['BGT' => Role::AdminGroup]);
    }

    public function test_default_currencies_and_logistics_units_are_available(): void
    {
        $this->assertSame(['IDR', 'USD', 'SGD', 'EUR', 'CNY'], Currency::codes());
        $names = MasterUnit::activeNames();

        foreach (['per kontainer 40HC', 'per B/L', 'per AWB', 'per CBM', 'per PIB', 'per truk', 'per pallet per hari', 'per demurrage day'] as $unit) {
            $this->assertContains($unit, $names);
        }
    }

    public function test_pages_follow_settings_permissions(): void
    {
        $this->actingAs($this->admin())->get(route('settings.currencies'))->assertOk()->assertSee('Perbarui kurs sekarang')->assertSee('USD');
        $this->get(route('settings.units'))->assertOk()->assertSee('per kontainer');

        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $this->actingAs($sales)->get(route('settings.currencies'))->assertForbidden();
        $this->post(route('settings.currencies.store'), ['code' => 'JPY', 'name' => 'Yen', 'exponent' => 0])->assertForbidden();
        $this->post(route('settings.units.store'), ['name' => 'per x'])->assertForbidden();
    }

    public function test_admin_can_add_edit_and_deactivate_a_currency(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('settings.currencies.store'), ['code' => 'jpy', 'name' => 'Yen Jepang', 'exponent' => 0, 'rate_idr' => '108,5'])->assertSessionHasNoErrors();
        $jpy = MasterCurrency::query()->where('code', 'JPY')->sole();
        $this->assertSame(108.5, $jpy->rate_idr);
        $this->assertFalse($jpy->auto_rate);
        $this->assertSame('JPY', Currency::from('JPY')->value);

        $this->put(route('settings.currencies.update', $jpy), ['name' => 'Yen', 'active' => 0, 'auto_rate' => 0, 'rate_idr' => '110'])->assertSessionHasNoErrors();
        $this->assertSame(110.0, $jpy->fresh()->rate_idr);
        $this->assertNotContains('JPY', array_map(fn ($c) => $c->value, Currency::active()));
        $this->assertNotNull(Currency::tryFrom('JPY'));                     // nonaktif tetap dikenali untuk data lama

        $this->put(route('settings.currencies.update', $jpy), ['name' => 'Yen', 'active' => 1, 'auto_rate' => 0, 'rate_idr' => ''])->assertSessionHasErrors('rate_idr');
        $this->post(route('settings.currencies.store'), ['code' => 'USD', 'name' => 'Dobel', 'exponent' => 2])->assertSessionHasErrors('code');
    }

    public function test_base_currency_and_used_currencies_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin());
        $idr = MasterCurrency::query()->where('code', 'IDR')->sole();

        $this->delete(route('settings.currencies.destroy', $idr))->assertSessionHasErrors('currency');
        $this->assertTrue(MasterCurrency::query()->where('code', 'IDR')->exists());

        $eur = MasterCurrency::query()->where('code', 'EUR')->sole();
        $this->delete(route('settings.currencies.destroy', $eur))->assertSessionHasNoErrors();
        $this->assertFalse(MasterCurrency::query()->where('code', 'EUR')->exists());
    }

    public function test_sync_updates_auto_rates_only_and_never_overwrites_manual_ones(): void
    {
        MasterCurrency::query()->where('code', 'SGD')->update(['auto_rate' => false, 'rate_idr' => 12000]);
        Http::fake(['open.er-api.com/*' => Http::response(['result' => 'success', 'rates' => ['USD' => 0.0000625, 'SGD' => 0.0000833, 'EUR' => 0.0000571, 'CNY' => 0.000444]])]);

        $this->actingAs($this->admin())->post(route('settings.currencies.sync'))->assertSessionHasNoErrors();

        $this->assertSame(16000.0, MasterCurrency::query()->where('code', 'USD')->value('rate_idr'));
        $this->assertSame(12000.0, MasterCurrency::query()->where('code', 'SGD')->value('rate_idr'));
        $this->assertEquals(round(1 / 0.0000571, 4), MasterCurrency::query()->where('code', 'EUR')->value('rate_idr'));
        $this->assertNotNull(MasterCurrency::query()->where('code', 'USD')->value('rate_updated_at'));
    }

    public function test_sync_falls_back_to_the_second_source_and_reports_failure(): void
    {
        Http::fake(['open.er-api.com/*' => Http::response('', 500), 'api.frankfurter.dev/*' => Http::response(['rates' => ['USD' => 0.00006, 'SGD' => 0.00008, 'EUR' => 0.00005, 'CNY' => 0.0004]])]);
        $this->artisan('currency:sync')->assertSuccessful();
        $this->assertEquals(round(1 / 0.00006, 4), MasterCurrency::query()->where('code', 'USD')->value('rate_idr'));

    }

    public function test_sync_failure_keeps_old_rates_and_reports_it(): void
    {
        MasterCurrency::query()->where('code', 'USD')->update(['rate_idr' => 16100]);
        Http::fake(['*' => Http::response('', 500)]);

        $this->artisan('currency:sync')->assertFailed();
        $this->assertSame(16100.0, MasterCurrency::query()->where('code', 'USD')->value('rate_idr'));
        $this->actingAs($this->admin())->post(route('settings.currencies.sync'))->assertSessionHasErrors('currency');
    }

    public function test_admin_manages_units(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('settings.units.store'), ['name' => 'per bonded run'])->assertSessionHasNoErrors();
        $unit = MasterUnit::query()->where('name', 'per bonded run')->sole();
        $this->post(route('settings.units.store'), ['name' => 'per bonded run'])->assertSessionHasErrors('name');

        $this->put(route('settings.units.update', $unit), ['name' => 'per bonded trip', 'active' => 0])->assertSessionHasNoErrors();
        $this->assertNotContains('per bonded trip', MasterUnit::activeNames());

        $this->delete(route('settings.units.destroy', $unit))->assertSessionHasNoErrors();
        $this->assertFalse(MasterUnit::query()->where('name', 'per bonded trip')->exists());
    }

    public function test_rate_inquiry_currency_choices_come_from_the_currency_configuration(): void
    {
        MasterCurrency::query()->create(['code' => 'JPY', 'name' => 'Yen Jepang', 'exponent' => 0, 'auto_rate' => false, 'rate_idr' => 108, 'active' => true, 'sort' => 9]);
        MasterCurrency::query()->where('code', 'CNY')->update(['active' => false]);

        $labels = array_map(fn ($c) => $c->label(), Currency::active());
        $this->assertContains('JPY · Yen Jepang', $labels);
        $this->assertNotContains('CNY · Yuan', $labels);
    }
}
