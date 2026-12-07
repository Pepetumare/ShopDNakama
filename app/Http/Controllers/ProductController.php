<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductCollection;
use App\Services\StorefrontListings;
use App\Support\SeoMetadata;
use App\Support\StoreImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function show(Request $request, Product $product, StorefrontListings $listings): View|RedirectResponse
    {
        $product = Product::withAvailability()->with(['category', 'images'])->whereKey($product->id)->firstOrFail();
        abort_unless(Product::storefront()->whereKey($product->id)->exists(), 404);
        $volume = $product->collectionVolume;
        if ($volume && ($collection = ProductCollection::published()->find($volume->product_collection_id))) {
            return to_route('collections.show', ['collection' => $collection, 'tomo' => $volume->volume_number]);
        }
        if ($request->user()) {
            $product->loadExists(['favoritedBy as is_favorite' => fn ($users) => $users->whereKey($request->user()->id)]);
        }
        $category = $product->category->name;
        $related = $listings->query(['categoria' => $product->category->slug], $request->user()?->id)
            ->whereKeyNot($product->id)->latest('products.created_at')->orderByDesc('products.id')->limit(4)->get();

        $description = $product->short_description ?: $product->description;
        $metaDescription = SeoMetadata::description(
            $product->name.'. Categoría: '.$category.'. '.$description,
            $product->name.' de '.$category.'. Consulta sus detalles y disponibilidad en Shop D. Nakama.'
        );
        $firstImage = $product->images->first();
        $metaImage = $firstImage && Storage::disk('public')->exists($firstImage->image)
            ? StoreImage::url($firstImage->image)
            : asset('android-chrome-512x512.png');

        return view('product.show', [
            'product' => $product,
            'category' => $category,
            'related' => $related,
            'metaTitle' => $product->name.' | '.$category.' en Shop D. Nakama',
            'metaDescription' => $metaDescription,
            'canonical' => route('producto.show', $product),
            'metaImage' => $metaImage,
            'metaImageAlt' => $firstImage?->alt_text ?: $product->name,
            'ogType' => 'product',
        ]);
    }
}
