<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_manifest_is_valid_and_points_to_existing_icons(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('standalone', $manifest['display']);
        $this->assertNotEmpty($manifest['icons']);
        $this->assertSame('/admin-panel/', $manifest['id']);
        $this->assertSame('/admin-panel/', $manifest['scope']);
        $this->assertStringStartsWith('/admin-panel/dashboard', $manifest['start_url']);
        $this->assertContains('maskable', array_column($manifest['icons'], 'purpose'));
        $this->assertContains('any', array_column($manifest['icons'], 'purpose'));
        $this->assertGreaterThanOrEqual(2, count($manifest['shortcuts']));

        foreach ($manifest['shortcuts'] as $shortcut) {
            $this->assertStringStartsWith('/', $shortcut['url']);
            $this->assertStringStartsWith($manifest['scope'], $shortcut['url']);
        }

        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
            [$w, $h] = getimagesize(public_path(ltrim($icon['src'], '/')));
            $this->assertSame($icon['sizes'], "{$w}x{$h}");
        }
    }

    public function test_service_worker_never_caches_pages_or_non_get_requests(): void
    {
        $sw = file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("request.method !== 'GET'", $sw);
        $this->assertStringContainsString('/build/', $sw);
        $this->assertFileExists(public_path('offline.html'));
    }

    public function test_layout_links_the_manifest(): void
    {
        $this->get('/admin-panel/login')->assertOk();
        foreach (['layouts/app', 'layouts/guest', 'account/login'] as $view) {
            $this->assertStringContainsString("@include('partials.head'", file_get_contents(resource_path("views/{$view}.blade.php")), $view);
        }
    }

    public function test_every_layout_links_the_manifest_and_ios_meta(): void
    {
        foreach (['partials/head'] as $view) {
            $src = file_get_contents(resource_path("views/{$view}.blade.php"));
            $this->assertStringContainsString('manifest.webmanifest', $src, $view);
            $this->assertStringContainsString('apple-mobile-web-app-capable', $src, $view);
            $this->assertStringContainsString('apple-touch-icon', $src, $view);
        }
    }
}
