<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Services\StorefrontListings;
use App\Support\SeoMetadata;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function __invoke(Request $request, StorefrontListings $listings): View
    {
        $categories = Category::storefront()->orderBy('sort_order')->orderBy('name')->pluck('name', 'slug')->all();
        $prices = ['menos-10000' => 'Menos de $10.000', '10000-30000' => '$10.000 - $30.000', '30000-50000' => '$30.000 - $50.000', 'mas-50000' => 'Más de $50.000'];
        $filters = $request->validate([
            'categoria' => ['nullable', 'string', 'max:255'],
            'q' => ['nullable', 'string', 'max:255'],
            'precio' => ['nullable', 'string'],
            'disponibilidad' => ['nullable', 'string'],
            'orden' => ['nullable', 'string'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = $listings->query($filters, $request->user()?->id);
        match ($filters['orden'] ?? '') {
            'precio-menor' => $query->orderByRaw(Product::EFFECTIVE_PRICE_SQL.' ASC'),
            'precio-mayor' => $query->orderByRaw(Product::EFFECTIVE_PRICE_SQL.' DESC'),
            'nombre' => $query->orderByRaw('COALESCE(listings.series_name, products.name)'),
            'recientes' => $query->latest('products.created_at'),
            default => $query->orderByRaw('COALESCE(listings.series_order, 0)')->latest('products.created_at'),
        };
        $products = $query->orderByDesc('products.id')->paginate(8)->withQueryString();

        $categoryLabel = $categories[$filters['categoria'] ?? ''] ?? null;
        $titleParts = [];
        if (filled($filters['q'] ?? null)) {
            $titleParts[] = 'Resultados para «'.Str::limit($filters['q'], 55, '…').'»';
        }
        if ($categoryLabel) {
            $titleParts[] = $categoryLabel;
        }
        if (filled($filters['precio'] ?? null)) {
            $titleParts[] = $prices[$filters['precio']] ?? $filters['precio'];
        }
        if (filled($filters['disponibilidad'] ?? null)) {
            $titleParts[] = ['stock' => 'Disponible', 'agotado' => 'Agotado'][$filters['disponibilidad']] ?? $filters['disponibilidad'];
        }
        if (filled($filters['orden'] ?? null)) {
            $titleParts[] = ['recientes' => 'Más recientes', 'precio-menor' => 'Precio menor', 'precio-mayor' => 'Precio mayor', 'nombre' => 'Por nombre'][$filters['orden']] ?? $filters['orden'];
        }
        if ($page = (int) ($filters['page'] ?? 1)) {
            if ($page > 1) {
                $titleParts[] = 'Página '.$page;
            }
        }
        $catalogTitle = ($titleParts ? implode(' · ', $titleParts).' | ' : '').'Catálogo | Shop D. Nakama';
        $hasFilters = collect($filters)->except('page')->filter(fn ($value) => filled($value))->isNotEmpty();
        $page = (int) ($filters['page'] ?? 1);
        $canonical = $page > 1
            ? SeoMetadata::https(route('catalogo', $filters))
            : route('catalogo');

        return view('store.catalog', [
            'products' => $products,
            'categories' => $categories,
            'prices' => $prices,
            'metaTitle' => $catalogTitle,
            'metaDescription' => filled($filters['q'] ?? null)
                ? SeoMetadata::description('Resultados del catálogo de Shop D. Nakama para '.$filters['q'].'. Revisa los productos y su disponibilidad actual.')
                : SeoMetadata::description($categoryLabel ? 'Explora productos de '.$categoryLabel.' en Shop D. Nakama.' : 'Explora el catálogo de mangas, figuras de anime y coleccionables de Shop D. Nakama.'),
            'canonical' => $canonical,
            'metaRobots' => $hasFilters || $page > 1 ? 'noindex,follow' : 'index,follow',
        ]);
    }
}
