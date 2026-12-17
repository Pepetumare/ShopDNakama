<?php

namespace Tests\Feature;

use App\Models\StorefrontBrandingSetting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\StoreTestCase;

class StorefrontBrandingTest extends StoreTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_branding_settings_are_admin_only_and_linked_from_contact_configuration(): void
    {
        $this->get(route('housekeeping.settings.branding.edit'))
            ->assertRedirect(route('housekeeping.login'));

        $this->actingAs(User::factory()->create())
            ->get(route('housekeeping.settings.branding.edit'))
            ->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('housekeeping.settings.contact.edit'))
            ->assertOk()
            ->assertSee('Imágenes de la tienda')
            ->assertSee(route('housekeeping.settings.branding.edit'), false);
    }

    public function test_logo_and_hero_uploads_are_independent_and_restored_independently(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('housekeeping.settings.branding.logo'), [
            'logo' => UploadedFile::fake()->image('logo.png', 500, 500),
        ])->assertRedirect(route('housekeeping.settings.branding.edit'));

        $logoPath = StorefrontBrandingSetting::query()->findOrFail(1)->logo_path;
        $this->assertStringStartsWith('storefront/branding/logos/', $logoPath);
        Storage::disk('public')->assertExists($logoPath);

        $this->post(route('housekeeping.settings.branding.hero'), [
            'hero' => UploadedFile::fake()->image('home.jpg', 1600, 900),
        ])->assertRedirect(route('housekeeping.settings.branding.edit'));

        $settings = StorefrontBrandingSetting::query()->findOrFail(1);
        $heroPath = $settings->hero_path;
        $this->assertStringStartsWith('storefront/branding/heroes/', $heroPath);
        $this->assertSame($logoPath, $settings->logo_path);
        Storage::disk('public')->assertExists($heroPath);

        $this->post(route('housekeeping.settings.branding.logo.restore'))
            ->assertRedirect(route('housekeeping.settings.branding.edit'));
        $settings->refresh();
        $this->assertNull($settings->logo_path);
        $this->assertSame($heroPath, $settings->hero_path);

        $this->post(route('housekeeping.settings.branding.logo'), [
            'logo' => UploadedFile::fake()->image('logo.webp', 800, 400),
        ])->assertRedirect(route('housekeeping.settings.branding.edit'));
        $logoPath = $settings->refresh()->logo_path;

        $this->post(route('housekeeping.settings.branding.hero.restore'))
            ->assertRedirect(route('housekeeping.settings.branding.edit'));
        $settings->refresh();
        $this->assertSame($logoPath, $settings->logo_path);
        $this->assertNull($settings->hero_path);
        Storage::disk('public')->assertExists($logoPath);
    }

    public function test_public_logo_and_home_hero_use_custom_files_without_changing_catalog_art(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('housekeeping.settings.branding.logo'), ['logo' => UploadedFile::fake()->image('logo.png', 450, 450)]);
        $this->post(route('housekeeping.settings.branding.hero'), ['hero' => UploadedFile::fake()->image('hero.webp', 1600, 900)]);

        $settings = StorefrontBrandingSetting::query()->findOrFail(1);
        $logoUrl = Storage::disk('public')->url($settings->logo_path);
        $heroUrl = Storage::disk('public')->url($settings->hero_path);

        $home = $this->get(route('home'))->assertOk()
            ->assertSee('brand-logo--custom', false)
            ->assertSee($logoUrl, false)
            ->assertSee('hero-art--custom', false)
            ->assertSee($heroUrl, false);
        $this->assertSame(2, substr_count($home->getContent(), $logoUrl));

        $this->get(route('catalogo'))->assertOk()
            ->assertDontSee('hero-art--custom', false)
            ->assertSee('shop-reference.png', false);
    }

    public function test_missing_or_unsafe_saved_paths_fall_back_without_broken_images(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $settings = StorefrontBrandingSetting::query()->findOrFail(1);
        $settings->update([
            'logo_path' => 'storefront/branding/logos/missing.png',
            'hero_path' => '../outside/image.jpg',
        ]);

        $this->get(route('home'))->assertOk()
            ->assertDontSee('storefront/branding/logos/missing.png', false)
            ->assertDontSee('hero-art--custom', false)
            ->assertSee('shop-reference.png', false);

        $this->get(route('housekeeping.settings.branding.edit'))->assertOk()
            ->assertSee('El archivo guardado no está disponible. La tienda muestra el logo original.');
    }

    public function test_svg_fake_files_and_invalid_dimensions_are_rejected_without_replacing_current_logo(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('housekeeping.settings.branding.logo'), [
            'logo' => UploadedFile::fake()->image('logo.png', 400, 400),
        ]);
        $oldPath = StorefrontBrandingSetting::query()->findOrFail(1)->logo_path;

        foreach ([
            UploadedFile::fake()->createWithContent('active.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            UploadedFile::fake()->createWithContent('fake.png', '<html>not an image</html>'),
            UploadedFile::fake()->image('tiny.png', 24, 24),
            UploadedFile::fake()->create('large.png', 5121, 'image/png'),
        ] as $upload) {
            $this->post(route('housekeeping.settings.branding.logo'), ['logo' => $upload])
                ->assertSessionHasErrors('logo');
            $this->assertSame($oldPath, StorefrontBrandingSetting::query()->findOrFail(1)->logo_path);
            Storage::disk('public')->assertExists($oldPath);
        }
    }

    public function test_new_file_is_removed_if_its_database_reference_cannot_be_saved(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('housekeeping.settings.branding.logo'), [
            'logo' => UploadedFile::fake()->image('original.png', 400, 400),
        ])->assertRedirect(route('housekeeping.settings.branding.edit'));
        $originalPath = StorefrontBrandingSetting::query()->findOrFail(1)->logo_path;

        StorefrontBrandingSetting::saving(function (StorefrontBrandingSetting $settings): void {
            if ($settings->isDirty('logo_path')) {
                throw new \RuntimeException('Simulated reference persistence failure.');
            }
        });

        $this->post(route('housekeeping.settings.branding.logo'), [
            'logo' => UploadedFile::fake()->image('replacement.png', 400, 400),
        ])->assertServerError();

        $this->assertSame($originalPath, StorefrontBrandingSetting::query()->findOrFail(1)->logo_path);
        Storage::disk('public')->assertExists($originalPath);
        $this->assertCount(1, Storage::disk('public')->allFiles('storefront/branding'));
    }
}
