<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductCollection;
use App\Support\SeoMetadata;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = [
            SeoMetadata::https(route('home')),
            SeoMetadata::https(route('catalogo')),
        ];

        $products = Product::storefront()
            ->whereDoesntHave('collectionVolume', fn ($volume) => $volume->whereHas('collection', fn ($collection) => $collection->published()))
            ->orderBy('slug')->get(['slug']);
        foreach ($products as $product) {
            $urls[] = SeoMetadata::https(route('producto.show', $product));
        }

        $collections = ProductCollection::published()
            ->whereHas('volumes.product', fn ($product) => $product->storefront())
            ->orderBy('slug')->get(['slug']);
        foreach ($collections as $collection) {
            $urls[] = SeoMetadata::https(route('collections.show', $collection));
        }

        return response()->view('sitemap', compact('urls'), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
