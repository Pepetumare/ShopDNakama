<section class="shop-hero" aria-labelledby="hero-title">
    <div @class(['hero-art', 'hero-art--custom' => $storefrontBranding->hero()['custom']]) @if ($storefrontBranding->hero()['custom']) style="--hero-image:url('{{ $storefrontBranding->hero()['url'] }}')" @endif aria-hidden="true"></div>
    <x-store.art :x="0" :y="184" :w="58" :h="294" class="hero-blossoms" aria-hidden="true" />
    <div class="shop-container hero-content"><p class="eyebrow">ANIME · CULTURA GEEK · TU PASIÓN EN UN SOLO LUGAR</p><h1 id="hero-title">Tu tienda de <em>anime</em><br> y cultura geek</h1><p>Manga, figuras, accesorios, billeteras, coleccionables<br class="d-none d-lg-block"> y mucho más. Todo para verdaderos nakamas.</p><a class="shop-button red" href="#productos">Explorar catálogo <x-store.icon name="arrow"/></a></div>
</section>
