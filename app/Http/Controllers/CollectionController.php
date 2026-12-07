<?php

namespace App\Http\Controllers;

use App\Models\ProductCollection;
use App\Models\ProductCollectionVolume;
use App\Support\Price;
use App\Support\SeoMetadata;
use App\Support\StoreImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class CollectionController extends Controller
{
    public function __invoke(Request $request, ProductCollection $collection): View
    {
        abort_unless(ProductCollection::published()->whereKey($collection->id)->exists(), 404);
        $collection->load('category');
        $volumes = $collection->volumes()
            ->whereHas('product', fn (Builder $product) => $product->storefront())
            ->with(['product' => fn ($product) => $product->withAvailability()->with('images')->withFavoriteState($request->user()?->id)])
            ->orderBy('sort_order')->orderBy('volume_number')->get();
        abort_if($volumes->isEmpty(), 404);

        $requested = $request->integer('tomo');
        $selected = $volumes->firstWhere('volume_number', $requested)
            ?? $volumes->first(fn (ProductCollectionVolume $volume) => $volume->product->available_stock > 0)
            ?? $volumes->first();

        $details = $volumes->mapWithKeys(function (ProductCollectionVolume $volume) {
            $product = $volume->product;
            $images = $product->images->map(fn ($image) => [
                'url' => StoreImage::url($image->image),
                'alt' => $image->alt_text ?: $product->name,
            ])->all();

            return [$volume->volume_number => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku ?: 'Por confirmar',
                'stock' => $product->available_stock,
                'availability' => $product->availability_label,
                'price' => Price::clp($product->current_price),
                'previousPrice' => $product->on_sale ? Price::clp($product->price) : null,
                'description' => $product->description ?: $product->short_description,
                'images' => $images ?: [['url' => StoreImage::url(null), 'alt' => $product->name]],
            ]];
        });

        $collectionImageExists = $collection->image && Storage::disk('public')->exists($collection->image);
        $selectedImage = $selected->product->images->first();
        $metaImage = $collectionImageExists
            ? StoreImage::url($collection->image)
            : ($selectedImage && Storage::disk('public')->exists($selectedImage->image)
                ? StoreImage::url($selectedImage->image)
                : asset('android-chrome-512x512.png'));
        $metaDescription = SeoMetadata::description(
            $collection->seo_description ?: $collection->description,
            'Explora la colección '.$collection->name.' de '.$collection->category->name.' en Shop D. Nakama.'
        );

        return view('product.collection', [
            'collection' => $collection,
            'volumes' => $volumes,
            'details' => $details,
            'selected' => $selected->volume_number,
            'initial' => $details[$selected->volume_number],
            'metaTitle' => $collection->seo_title ?: $collection->name.' | Shop D. Nakama',
            'metaDescription' => $metaDescription,
            'canonical' => route('collections.show', $collection),
            'metaImage' => $metaImage,
            'metaImageAlt' => $collection->name,
        ]);
    }
}
