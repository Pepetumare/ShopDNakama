@props(['category', 'alt' => null])
<img {{ $attributes->class(['store-image']) }} src="{{ $category->display_image_url }}" alt="{{ $alt ?? $category->name }}" loading="lazy" decoding="async">
