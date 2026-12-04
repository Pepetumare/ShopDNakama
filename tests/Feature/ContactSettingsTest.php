<?php

namespace Tests\Feature;

use App\Models\PublicContactSetting;
use App\Models\User;
use Tests\StoreTestCase;

class ContactSettingsTest extends StoreTestCase
{
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'address' => 'Portal Mariquina, Local 8, San José de la Mariquina, Región de los Ríos.',
            'map_embed_url' => 'https://www.google.com/maps/embed?pb=abc',
            'directions_url' => 'https://www.google.com/maps/dir/?api=1&destination=Shop',
            'instagram_url' => 'https://www.instagram.com/shopdnakama/',
            'instagram_enabled' => '1',
            'facebook_url' => 'https://www.facebook.com/shopdnakama/',
            'facebook_enabled' => '1',
            'tiktok_url' => 'https://www.tiktok.com/@shopdnakama',
            'tiktok_enabled' => '1',
            'whatsapp_number' => '56912345678',
            'whatsapp_enabled' => '1',
        ], $overrides);
    }

    public function test_homepage_keeps_contact_in_compact_footer_and_uses_legacy_whatsapp_fallback(): void
    {
        config(['services.whatsapp.number' => '56987654321']);

        $response = $this->get(route('home'))->assertOk()
            ->assertSee('id="contacto"', false)
            ->assertSee('Contacto')
            ->assertSee('Ver ubicación en Google Maps')
            ->assertSee('href="https://www.google.com/maps/dir/?api=1&amp;destination=Shop%20D.%20Nakama%2C%20San%20Jos%C3%A9%20de%20la%20Mariquina"', false)
            ->assertSee('https://wa.me/56987654321', false);

        $this->assertSame(1, substr_count($response->getContent(), 'id="contacto"'));
        $this->assertStringNotContainsString('<iframe', $response->getContent());
        $this->assertStringNotContainsString('Visítanos y contáctanos', $response->getContent());
        $this->assertDatabaseCount('public_contact_settings', 0);
    }

    public function test_whatsapp_is_hidden_when_there_is_no_valid_configured_or_saved_number(): void
    {
        config(['services.whatsapp.number' => 'not-a-number']);

        $this->get(route('home'))->assertOk()
            ->assertDontSee('wa.me/')
            ->assertDontSee('class="store-whatsapp"', false);
    }

    public function test_admin_can_save_public_links_and_the_same_whatsapp_number_is_used_everywhere(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('housekeeping.settings.contact.edit'))
            ->assertOk()
            ->assertSee('Contacto y redes');

        $this->put(route('housekeeping.settings.contact.update'), $this->payload())->assertSessionHasNoErrors();

        $saved = PublicContactSetting::query()->findOrFail(1);
        $this->assertSame('56912345678', $saved->whatsapp_number);
        $this->assertTrue($saved->whatsapp_enabled);

        $this->get(route('home'))->assertOk()
            ->assertSee('id="contacto"', false)
            ->assertSee('San José de la Mariquina')
            ->assertSee('href="https://www.instagram.com/shopdnakama/"', false)
            ->assertSee('aria-label="Instagram (se abre en una pestaña nueva)"', false)
            ->assertSee('aria-label="Facebook (se abre en una pestaña nueva)"', false)
            ->assertSee('aria-label="TikTok (se abre en una pestaña nueva)"', false)
            ->assertSee('https://wa.me/56912345678', false)
            ->assertSee('href="https://www.google.com/maps/dir/?api=1&amp;destination=Shop"', false)
            ->assertDontSee('store-contact-map', false)
            ->assertDontSee('<iframe', false);
    }

    public function test_legacy_whatsapp_number_remains_as_a_fallback_until_a_new_number_is_saved(): void
    {
        config(['services.whatsapp.number' => '56987654321']);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->put(route('housekeeping.settings.contact.update'), $this->payload([
                'whatsapp_number' => '',
                'whatsapp_enabled' => '0',
            ]))->assertSessionHasNoErrors();

        $saved = PublicContactSetting::query()->findOrFail(1);
        $this->assertSame('56987654321', $saved->whatsapp_number);
        $this->assertFalse($saved->whatsapp_enabled);
    }

    public function test_disabled_social_links_and_whatsapp_are_not_rendered(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->put(route('housekeeping.settings.contact.update'), $this->payload([
                'instagram_enabled' => '0', 'facebook_enabled' => '0', 'tiktok_enabled' => '0', 'whatsapp_enabled' => '0',
            ]))->assertSessionHasNoErrors();

        $this->get(route('home'))->assertOk()
            ->assertDontSee('instagram.com/shopdnakama')
            ->assertDontSee('facebook.com/shopdnakama')
            ->assertDontSee('tiktok.com/@shopdnakama')
            ->assertDontSee('wa.me/56912345678');
    }

    public function test_public_address_is_rendered_as_text_not_html(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->put(route('housekeeping.settings.contact.update'), $this->payload(['address' => '<script>alert(1)</script>']))
            ->assertSessionHasNoErrors();

        $this->get(route('home'))->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_invalid_saved_public_links_are_not_rendered(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->put(route('housekeeping.settings.contact.update'), $this->payload())->assertSessionHasNoErrors();
        PublicContactSetting::query()->findOrFail(1)->update([
            'directions_url' => 'javascript:alert(1)',
            'instagram_url' => 'https://instagram.example.invalid/shop',
        ]);

        $this->get(route('home'))->assertOk()
            ->assertDontSee('Ver ubicación en Google Maps')
            ->assertDontSee('instagram.example.invalid')
            ->assertDontSee('javascript:alert(1)');
    }

    public function test_contact_anchor_is_unique_and_navbar_target_works_on_store_pages(): void
    {
        foreach ([route('home'), route('catalogo')] as $url) {
            $response = $this->get($url)->assertOk()->assertSee('href="'.route('home').'#contacto"', false);
            $this->assertSame(1, substr_count($response->getContent(), 'id="contacto"'));
            $this->assertStringNotContainsString('<iframe', $response->getContent());
        }
    }

    public function test_contact_settings_reject_unsafe_hosts_http_and_embedded_html(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        foreach ([
            ['map_embed_url' => 'https://evil.example/maps/embed?pb=x'],
            ['map_embed_url' => 'https://www.google.com/maps/dir/?api=1'],
            ['map_embed_url' => 'http://www.google.com/maps/embed?pb=x'],
            ['directions_url' => 'https://maps.google.evil.example/maps/dir/'],
            ['instagram_url' => 'https://evil.example/shop'],
            ['facebook_url' => 'javascript:alert(1)'],
            ['tiktok_url' => '<iframe src="https://www.tiktok.com"></iframe>'],
            ['whatsapp_number' => '+56912345678'],
            ['whatsapp_number' => '569 1234 5678'],
        ] as $override) {
            $this->put(route('housekeeping.settings.contact.update'), $this->payload($override))->assertSessionHasErrors();
            $this->assertDatabaseCount('public_contact_settings', 0);
        }
    }

    public function test_enabled_channels_require_a_destination_and_admin_routes_remain_protected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->put(route('housekeeping.settings.contact.update'), $this->payload(['instagram_url' => '', 'whatsapp_number' => '']))
            ->assertSessionHasErrors(['instagram_url', 'whatsapp_number']);
        $this->assertDatabaseCount('public_contact_settings', 0);

        auth()->logout();
        $this->get(route('housekeeping.settings.contact.edit'))->assertRedirect(route('housekeeping.login'));
        $this->put(route('housekeeping.settings.contact.update'), $this->payload())->assertRedirect(route('housekeeping.login'));

        $this->actingAs(User::factory()->create());
        $this->get(route('housekeeping.settings.contact.edit'))->assertForbidden();
        $this->put(route('housekeeping.settings.contact.update'), $this->payload())->assertForbidden();
    }
}
