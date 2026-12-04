<?php

namespace Tests\Feature;

use App\Models\ProductCollection;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\StoreTestCase;

class SeoMetadataTest extends StoreTestCase
{
    public function test_home_has_chilean_social_metadata_and_https_canonical_in_server_html(): void
    {
        $response = $this->get(route('home'))->assertOk();

        $response->assertSee('<html lang="es-CL">', false)
            ->assertSee('<title>Shop D. Nakama | Mangas, figuras y anime en Chile</title>', false)
            ->assertSee('Compra mangas, figuras de anime y coleccionables en Shop D. Nakama.', false)
            ->assertSee('<link rel="canonical" href="https://', false)
            ->assertSee('property="og:locale" content="es_CL"', false)
            ->assertSee('name="twitter:card" content="summary_large_image"', false)
            ->assertSee('https://'.parse_url(route('home'), PHP_URL_HOST).'/android-chrome-512x512.png', false);
    }

    public function test_catalog_filters_are_noindex_and_canonical_policy_preserves_pagination(): void
    {
        $filtered = $this->get(route('catalogo', ['categoria' => 'manga', 'q' => '<script>']))->assertOk();
        $filtered->assertSee('name="robots" content="noindex,follow"', false)
            ->assertSee('href="https://'.parse_url(route('catalogo'), PHP_URL_HOST).'/catalogo"', false)
            ->assertDontSee('<script>', false);

        for ($index = 1; $index <= 9; $index++) {
            $this->product(['name' => 'Producto SEO '.$index]);
        }
        $page = $this->get(route('catalogo', ['page' => 2]))->assertOk();
        $page->assertSee('name="robots" content="noindex,follow"', false)
            ->assertSee('href="https://'.parse_url(route('catalogo'), PHP_URL_HOST).'/catalogo?page=2"', false);

        $this->get(route('catalogo'))->assertSee('name="robots" content="index,follow"', false);
    }

    public function test_product_metadata_uses_real_details_and_first_real_image_and_hides_inactive_products(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/cover.png', 'test-image');
        $product = $this->product(['name' => 'Figura de prueba', 'description' => '<p>Figura coleccionable original.</p>']);
        $product->images()->create(['image' => 'products/cover.png', 'alt_text' => 'Figura en caja', 'is_primary' => true]);

        $response = $this->get(route('producto.show', $product))->assertOk();
        $response->assertSee('<title>Figura de prueba | Manga en Shop D. Nakama</title>', false)
            ->assertSee('Figura coleccionable original.', false)
            ->assertSee('property="og:type" content="product"', false)
            ->assertSee(Storage::disk('public')->url('products/cover.png'), false);

        $inactive = $this->product(['name' => 'Producto oculto', 'is_active' => false]);
        $this->get(route('producto.show', $inactive))->assertNotFound();

        $soldOut = $this->product(['name' => 'Producto agotado', 'stock' => 0]);
        $this->get(route('producto.show', $soldOut))->assertOk()
            ->assertSee('name="robots" content="index,follow"', false)
            ->assertSee('Producto agotado', false);
    }

    public function test_collection_seo_fields_and_volume_variant_share_the_collection_canonical(): void
    {
        $first = $this->product(['name' => 'Tomo uno']);
        $second = $this->product(['name' => 'Tomo dos']);
        $collection = ProductCollection::create([
            'category_id' => $first->category_id,
            'name' => 'Colección de prueba',
            'slug' => 'coleccion-de-prueba',
            'description' => 'Descripción pública de prueba.',
            'is_published' => true,
            'seo_title' => 'Título SEO de la colección',
            'seo_description' => 'Descripción SEO de la colección.',
        ]);
        $collection->volumes()->create(['product_id' => $first->id, 'volume_number' => 1]);
        $collection->volumes()->create(['product_id' => $second->id, 'volume_number' => 2]);

        $response = $this->get(route('collections.show', ['collection' => $collection, 'tomo' => 2]))->assertOk();
        $response->assertSee('<title>Título SEO de la colección</title>', false)
            ->assertSee('Descripción SEO de la colección.', false)
            ->assertSee('href="https://'.parse_url(route('collections.show', $collection), PHP_URL_HOST).'/coleccion/coleccion-de-prueba"', false)
            ->assertSee('Tomo dos', false);
    }

    public function test_sitemap_includes_only_public_catalog_and_published_collection_urls(): void
    {
        $visible = $this->product(['name' => 'Producto indexable']);
        $inactive = $this->product(['name' => 'Producto inactivo', 'is_active' => false]);
        $collection = ProductCollection::create([
            'category_id' => $visible->category_id, 'name' => 'Serie publicada', 'slug' => 'serie-publicada', 'is_published' => true,
        ]);
        $draft = ProductCollection::create([
            'category_id' => $visible->category_id, 'name' => 'Serie borrador', 'slug' => 'serie-borrador', 'is_published' => false,
        ]);
        $collection->volumes()->create(['product_id' => $visible->id, 'volume_number' => 1]);
        $draftProduct = $this->product(['name' => 'Producto borrador']);
        $draft->volumes()->create(['product_id' => $draftProduct->id, 'volume_number' => 1]);
        $soldOut = $this->product(['name' => 'Producto agotado sitemap', 'stock' => 0]);

        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('content-type', 'application/xml; charset=UTF-8');
        $dom = new \DOMDocument;
        $this->assertTrue($dom->loadXML($xml->getContent()));
        $xml->assertSee('https://'.parse_url(route('home'), PHP_URL_HOST).'/')
            ->assertSee('https://'.parse_url(route('catalogo'), PHP_URL_HOST).'/catalogo')
            ->assertSee('https://'.parse_url(route('collections.show', $collection), PHP_URL_HOST).'/coleccion/serie-publicada')
            ->assertSee('https://'.parse_url(route('producto.show', $draftProduct), PHP_URL_HOST).'/producto/'.$draftProduct->slug)
            ->assertSee('https://'.parse_url(route('producto.show', $soldOut), PHP_URL_HOST).'/producto/'.$soldOut->slug)
            ->assertDontSee('serie-borrador')
            ->assertDontSee('/producto/'.$inactive->slug)
            ->assertDontSee('/producto/'.$visible->slug);
        $this->assertStringNotContainsString('lastmod', $xml->getContent());
    }

    public function test_private_store_pages_are_noindex_and_remain_auth_protected(): void
    {
        $this->get(route('cart.index'))->assertOk()->assertSee('name="robots" content="noindex,follow"', false);
        $product = $this->product();
        $this->post(route('cart.store'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->get(route('checkout'))->assertOk()->assertSee('name="robots" content="noindex,follow"', false)
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store, private');
        $this->get(route('checkout.mercadopago.pending'))->assertOk()->assertSee('name="robots" content="noindex,follow"', false);
        $this->get(route('custom-requests.create'))->assertOk()->assertSee('name="robots" content="noindex,follow"', false);
        $this->get(route('login'))->assertOk()->assertSee('name="robots" content="noindex,follow"', false);
        $this->actingAs(User::factory()->create())->get(route('account.index'))
            ->assertOk()->assertSee('name="robots" content="noindex,follow"', false);
        $this->assertStringContainsString('Sitemap: https://shopdnakama.cl/sitemap.xml', file_get_contents(public_path('robots.txt')));
    }
}
