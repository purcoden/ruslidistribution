<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    public function test_landing_page_shows_the_businesses_without_starting_a_session(): void
    {
        $response = $this->get('/')
            ->assertOk()
            ->assertSee('ANA Food')
            ->assertSee('ANA Shop')
            ->assertSee('ANA Furniture')
            ->assertSee('href="'.route('grocery.app').'"', false)
            ->assertSee('href="'.route('store.app').'"', false)
            ->assertSee('Trade shop online')
            ->assertDontSee('Staff sign in')
            ->assertSee('Food distributor supplying shops and wholesalers')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeaderMissing('X-Robots-Tag')
            ->assertDontSee('manifest.webmanifest');

        $this->assertSame([], $response->headers->getCookies(), 'Public pages must not set cookies.');
    }

    public function test_each_online_shop_has_the_favicon_of_its_own_logo(): void
    {
        foreach (['store.app' => 'ana-food', 'furniture.app' => 'ana-furniture', 'grocery.app' => 'ana-shop'] as $route => $icon) {
            $page = $this->get(route($route))->assertOk();
            foreach (["{$icon}-48.png", "{$icon}-192.png", "{$icon}-180.png"] as $file) {
                $page->assertSee("images/favicon/{$file}?v=", false);
            }
        }
    }

    public function test_landing_page_does_not_offer_the_backoffice_app_to_signed_in_staff(): void
    {
        $this->actingAs($this->userWith(['SHOP' => Role::Administrator]))
            ->get('/')
            ->assertOk()
            ->assertDontSee('Dashboard');
    }

    public function test_old_staff_addresses_redirect_to_the_admin_panel(): void
    {
        $this->get('/login')->assertRedirect('/admin-panel/login');
        $this->get('/dashboard')->assertRedirect('/admin-panel/dashboard');
        $this->get('/users/5/edit')->assertRedirect('/admin-panel/users/5/edit');
        $this->get('/reset-password/abc123?email=sam%40example.com')->assertRedirect('/admin-panel/reset-password/abc123?email=sam%40example.com');
    }

    public function test_unknown_public_addresses_are_not_found(): void
    {
        $this->get('/wp-admin')->assertNotFound();
        $this->get('/loginx')->assertNotFound();
    }

    public function test_backoffice_pages_are_kept_out_of_search_engines(): void
    {
        $this->get('/admin-panel/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_an_https_app_url_makes_every_link_https_behind_a_tunnel(): void
    {
        config(['app.url' => 'https://shop.example.test']);
        (new AppServiceProvider($this->app))->boot();

        $this->assertStringStartsWith('https://', url('/ana-food'));
        $this->assertStringStartsWith('https://', asset('build/app.css'));
    }

    public function test_landing_page_shows_contact_details_and_hides_blank_ones(): void
    {
        config(['group.contact' => ['address' => '1 Test Street, Sydney NSW 2000', 'phone' => '+61 2 0000 0000', 'email' => '']]);

        $this->get('/')
            ->assertOk()
            ->assertSee('1 Test Street, Sydney NSW 2000')
            ->assertSee('href="tel:+61200000000"', false)
            ->assertDontSee('mailto:', false);
    }

    public function test_a_business_with_its_own_online_shop_links_to_it(): void
    {
        config(['group.businesses.FURN.url' => 'https://furniture.example.test']);

        $this->get('/')
            ->assertOk()
            ->assertSee('href="https://furniture.example.test"', false)
            ->assertSee('Shop online');
    }
}
