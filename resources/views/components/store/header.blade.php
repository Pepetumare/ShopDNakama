@php($navigationCategories = \App\Models\Category::storefront()->orderBy('sort_order')->orderBy('name')->get())
<header x-data="{ open: false, catalogMenu: false, accountMenu: false }" @keydown.escape.window="open = false; catalogMenu = false; accountMenu = false">
    <div class="utility-bar"><div class="shop-container d-flex justify-content-between align-items-center">
        <div class="utility-promises"><span><x-store.icon name="truck" size="20" /> Envíos a todo el país</span><span><x-store.icon name="shield" size="20" /> Pagos seguros</span><span><x-store.icon name="star" size="20" /> Productos originales</span></div>
        <div class="utility-actions"><a href="{{ route('home') }}#nakama" class="community-link">Únete a la tripulación</a>@auth @if(auth()->user()->isAdmin()) <a class="header-housekeeping" href="{{ route('housekeeping.dashboard') }}">Housekeeping</a> @endif @endauth</div>
    </div></div>
    <div class="shop-container brand-bar">
        <a href="{{ route('home') }}" class="brand" aria-label="Shop D. Nakama, inicio">@if ($storefrontBranding->logo()['custom'])<img class="brand-logo brand-logo--custom" src="{{ $storefrontBranding->logo()['url'] }}" alt="">@else<x-store.art :x="30" :y="42" :w="113" :h="113" label="Logo Shop D. Nakama" class="brand-logo"/>@endif<span><strong>SHOP D. <em>NAKAMA</em></strong><small>Anime · Manga · Figuras · Merch · Cultura Geek</small></span></a>
        <form action="{{ route('catalogo') }}" method="get" class="search-box"><label for="search" class="visually-hidden">Buscar productos</label><input id="search" name="q" value="{{ request('q') }}" placeholder="¿Qué estás buscando nakama?" type="search"><button aria-label="Buscar"><x-store.icon name="search" /></button></form>
        <div class="header-actions">
            <div class="account-menu-wrapper" @mouseenter="if (window.innerWidth > 767) accountMenu = true" @mouseleave="if (window.innerWidth > 767) accountMenu = false" @focusin="if (!$event.target.closest('.dropdown-toggle')) accountMenu = true" @focusout="if (!$el.contains($event.relatedTarget)) accountMenu = false" @click.outside="accountMenu = false">
                <div class="account-menu-trigger"><a href="{{ auth()->check() ? route('account.index') : route('login') }}"><x-store.icon name="user" size="28"/><span>Mi cuenta</span></a><button class="dropdown-toggle account-dropdown-toggle" type="button" aria-label="Mostrar accesos de Mi cuenta" aria-controls="account-quick-links" :aria-expanded="accountMenu" @click.stop="accountMenu = !accountMenu"><span aria-hidden="true">▾</span></button></div>
                <div id="account-quick-links" class="account-dropdown-panel" :class="{ 'is-open': accountMenu }">
                    @auth
                        <a href="{{ route('account.index') }}">Resumen de mi cuenta</a>
                        <a href="{{ route('account.data') }}">Mis datos</a>
                        <a href="{{ route('account.orders.index') }}">Mis pedidos</a>
                        <a href="{{ route('account.custom-requests.index') }}">Mis personalizados</a>
                        <a href="{{ route('account.favorites') }}">Favoritos</a>
                        @if(auth()->user()->isAdmin())<a href="{{ route('housekeeping.dashboard') }}">Housekeeping</a>@endif
                        <form method="post" action="{{ route('logout') }}">@csrf<button type="submit">Cerrar sesión</button></form>
                    @else
                        <a href="{{ route('login') }}">Iniciar sesión</a>
                        <a href="{{ route('register') }}">Crear cuenta</a>
                    @endauth
                </div>
            </div>
            <a href="{{ route('account.favorites') }}" aria-label="Favoritos: {{ $favoriteCount }}"><span class="header-action-icon"><x-store.icon name="heart" size="28"/><b class="header-count favorites-count" data-favorites-count="{{ $favoriteCount }}" aria-hidden="true">{{ $favoriteCount }}</b></span><span>Favoritos</span></a>
            <a href="{{ route('cart.index') }}" aria-label="Carrito: {{ $cartCount }}"><span class="header-action-icon"><x-store.icon name="cart" size="28"/><b class="header-count cart-count" data-cart-count="{{ $cartCount }}" aria-hidden="true">{{ $cartCount }}</b></span><span>Carrito</span></a>
        </div>
    </div>
    <nav class="main-nav" aria-label="Navegación principal"><div class="shop-container">
        <button class="mobile-menu" @click="open = !open" :aria-expanded="open" aria-controls="store-navigation"><x-store.icon name="menu"/> Menú</button>
        <div id="store-navigation" class="nav-links" :class="{ 'is-open': open }">
            <a href="{{ route('home') }}" @class(['active' => request()->routeIs('home')]) @click="open = false">⌂ Inicio</a>
            <div class="nav-dropdown" @mouseenter="if (window.innerWidth > 767) catalogMenu = true" @mouseleave="if (window.innerWidth > 767) catalogMenu = false" @focusin="if (!$event.target.closest('.dropdown-toggle')) catalogMenu = true" @focusout="if (!$el.contains($event.relatedTarget)) catalogMenu = false" @click.outside="catalogMenu = false">
                <div class="nav-dropdown-trigger"><a href="{{ route('catalogo') }}" @class(['active' => request()->routeIs('catalogo')]) @click="open = false">Catálogo</a><button class="dropdown-toggle catalog-dropdown-toggle" type="button" aria-label="Mostrar categorías del catálogo" aria-controls="catalog-quick-links" :aria-expanded="catalogMenu" @click.stop="catalogMenu = !catalogMenu"><span aria-hidden="true">▾</span></button></div>
                <div id="catalog-quick-links" class="nav-dropdown-panel" :class="{ 'is-open': catalogMenu }">
                    <a href="{{ route('catalogo') }}" @click="open = false">Ver todo el catálogo</a>
                    @foreach($navigationCategories as $category)
                        <a href="{{ route('catalogo', ['categoria' => $category->slug]) }}" @click="open = false">{{ $category->name }}</a>
                    @endforeach
                </div>
            </div>
            <a href="{{ route('custom-requests.create') }}" @class(['active' => request()->routeIs('custom-requests.*')]) @click="open = false">Personalizados</a>
            <a href="{{ route('catalogo', ['categoria' => 'ofertas']) }}" @click="open = false">● Ofertas</a>
            <a href="{{ route('home') }}#contacto" @click="open = false">Contacto</a>
        </div>
    </div></nav>
</header>
