<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HousekeepingPwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_housekeeping_manifest_is_independent_scoped_and_uses_existing_icons(): void
    {
        $manifest = json_decode(file_get_contents(public_path('housekeeping.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('Nakama Housekeeping', $manifest['name']);
        $this->assertSame('Housekeeping', $manifest['short_name']);
        $this->assertSame('/housekeeping', $manifest['id']);
        $this->assertSame('/housekeeping', $manifest['start_url']);
        $this->assertSame('/housekeeping', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('#10291c', $manifest['theme_color']);
        $this->assertSame('#ffffff', $manifest['background_color']);
        $this->assertStringStartsWith($manifest['scope'], $manifest['start_url']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }

        $storeManifest = json_decode(file_get_contents(public_path('site.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('Shop D. Nakama', $storeManifest['name']);
        $this->assertSame('/', $storeManifest['start_url']);
        $this->assertSame('browser', $storeManifest['display']);
        $this->get(route('home'))->assertOk()->assertDontSee('housekeeping.webmanifest', false);
    }

    public function test_guest_is_redirected_inside_pwa_and_admin_can_login_and_open_start_url(): void
    {
        $guest = $this->get('/housekeeping')->assertRedirect(route('housekeeping.login'));
        $this->assertStringContainsString('no-store', $guest->headers->get('Cache-Control'));

        $this->get(route('housekeeping.login'))->assertOk()
            ->assertSee(route('housekeeping.login.store'), false)
            ->assertDontSee('housekeeping.webmanifest', false);

        $admin = User::factory()->create(['role' => 'admin', 'password' => 'password']);
        $this->post(route('housekeeping.login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect('/housekeeping');
        $response = $this->get('/housekeeping')->assertOk();
        $response->assertSee('housekeeping.webmanifest', false)
            ->assertSee('apple-mobile-web-app-capable', false)
            ->assertSee('Lleva Housekeeping en tu teléfono', false)
            ->assertSee('Instalar Housekeeping', false);
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-cache', $response->headers->get('Cache-Control'));
    }

    public function test_expired_session_returns_to_in_scope_login_and_non_admin_is_denied(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('housekeeping.logout'))->assertRedirect('/');
        $this->get('/housekeeping/orders')->assertRedirect(route('housekeeping.login'));

        $denied = $this->actingAs(User::factory()->create(['role' => 'user']))
            ->get('/housekeeping')->assertForbidden();
        $this->assertStringContainsString('no-store', $denied->headers->get('Cache-Control'));
    }

    public function test_install_script_uses_browser_install_events_without_persistent_admin_storage(): void
    {
        $script = file_get_contents(resource_path('js/housekeeping-install.js'));
        $this->assertStringContainsString('beforeinstallprompt', $script);
        $this->assertStringContainsString('appinstalled', $script);
        $this->assertStringContainsString('display-mode: standalone', $script);
        $this->assertStringContainsString('navigator.standalone', $script);
        $this->assertStringNotContainsString('localStorage', $script);
        $this->assertStringNotContainsString('caches.open', $script);
        $this->assertStringNotContainsString('serviceWorker', $script);
    }
}
