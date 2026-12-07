<!DOCTYPE html>
<html lang="es-CL">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        $routeName = request()->route()?->getName();
        $homeTitle = 'Shop D. Nakama | Mangas, figuras y anime en Chile';
        $homeDescription = 'Compra mangas, figuras de anime y coleccionables en Shop D. Nakama. Descubre productos para tu colección, con envíos a todo Chile.';
        $seoTitle = filled($metaTitle ?? null) ? $metaTitle : (trim($__env->yieldContent('title')) ?: ($routeName === 'home' ? $homeTitle : 'Shop D. Nakama | Anime y cultura geek'));
        $seoDescription = \App\Support\SeoMetadata::description($metaDescription ?? null, $routeName === 'home' ? $homeDescription : 'Explora el catálogo de Shop D. Nakama y encuentra manga, figuras de anime y coleccionables.');
        $seoCanonical = \App\Support\SeoMetadata::https($canonical ?? url()->current());
        $seoImage = \App\Support\SeoMetadata::https($metaImage ?? asset('android-chrome-512x512.png'));
        $seoRobots = $metaRobots ?? (in_array($routeName, ['home', 'catalogo', 'producto.show', 'collections.show'], true) ? 'index,follow' : 'noindex,follow');
        if ($routeName === 'home' && request()->query->count() > 0) {
            $seoRobots = 'noindex,follow';
        }
    @endphp
    <title>{{ $seoTitle }}</title>
    <meta name="description" content="{{ $seoDescription }}">
    <link rel="canonical" href="{{ $seoCanonical }}">
    <meta name="robots" content="{{ $seoRobots }}">
    <meta property="og:type" content="{{ $ogType ?? 'website' }}">
    <meta property="og:locale" content="es_CL">
    <meta property="og:site_name" content="Shop D. Nakama">
    <meta property="og:title" content="{{ $seoTitle }}">
    <meta property="og:description" content="{{ $seoDescription }}">
    <meta property="og:url" content="{{ $seoCanonical }}">
    <meta property="og:image" content="{{ $seoImage }}">
    <meta property="og:image:alt" content="{{ $metaImageAlt ?? 'Shop D. Nakama' }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seoTitle }}">
    <meta name="twitter:description" content="{{ $seoDescription }}">
    <meta name="twitter:image" content="{{ $seoImage }}">
    @vite(['resources/css/store.css', 'resources/js/store.js'])
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="48x48" href="{{ asset('favicon-48x48.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    <meta name="theme-color" content="#006b2e">
</head>

<body style="--shop-reference:url('{{ asset('images/shop-reference.png') }}')">
    <a class="skip-link" href="#contenido">Saltar al contenido</a>
    <x-store.header />
    <main id="contenido">
        @if (session('favorite-status'))
            <div class="shop-container favorite-feedback">
                <p class="account-notice" role="status">{{ session('favorite-status') }}</p>
            </div>
        @endif
        @if (session('cart-status'))
            <div class="shop-container favorite-feedback">
                <p class="account-notice" role="status">{{ session('cart-status') }}</p>
            </div>
        @endif
        @if (session('cart-warning'))
            <div class="shop-container favorite-feedback">
                <p class="account-notice" role="alert">{{ session('cart-warning') }}</p>
            </div>
        @endif
        @if ($errors->any() && !request()->routeIs('checkout', 'checkout.*'))
            <div class="shop-container favorite-feedback">
                <div class="account-notice" role="alert">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            </div>
        @endif
        @yield('content')
    </main>
    <x-store.footer />
    @unless (request()->routeIs('checkout', 'checkout.*'))
        <x-store.whatsapp-button />
    @endunless
</body>

</html>
