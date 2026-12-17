@extends('housekeeping.layout')
@section('title', 'Imágenes de la tienda | Housekeeping')
@section('content')
<div class="hk-page-heading">
    <p>HOUSEKEEPING / CONFIGURACIÓN</p>
    <h1>Imágenes de la tienda</h1>
    <span>Actualiza el logo y la imagen principal por separado. Los recursos originales siguen disponibles como respaldo.</span>
</div>
<nav class="hk-settings-links" aria-label="Configuración de la tienda">
    <a href="{{ route('housekeeping.settings.contact.edit') }}">Contacto y redes</a>
    <a href="{{ route('housekeeping.settings.branding.edit') }}" aria-current="page">Imágenes de la tienda</a>
</nav>

<div class="hk-branding-grid">
    <section class="hk-panel hk-branding-section" aria-labelledby="branding-logo-title">
        <div class="hk-branding-heading">
            <div>
                <h2 id="branding-logo-title">Logo de la tienda</h2>
                <p>Este logo aparece en el encabezado y en el pie de página de Shop D. Nakama.</p>
            </div>
            <span class="hk-branding-state">{{ $logo['custom'] ? 'Personalizado' : 'Original' }}</span>
        </div>
        <div class="hk-branding-preview hk-branding-preview--logo">
            @if ($logo['custom'])
                <img src="{{ $logo['url'] }}" alt="Logo actualmente utilizado">
            @else
                <x-store.art :x="30" :y="42" :w="113" :h="113" label="Logo original de Shop D. Nakama" />
            @endif
        </div>
        @if ($logo['missing'])
            <p class="hk-branding-warning" role="status">El archivo guardado no está disponible. La tienda muestra el logo original.</p>
        @endif
        <form class="hk-branding-form" method="post" enctype="multipart/form-data" action="{{ route('housekeeping.settings.branding.logo') }}">
            @csrf
            <div class="hk-field">
                <label for="branding-logo">Seleccionar logo</label>
                <input id="branding-logo" name="logo" type="file" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" required aria-describedby="branding-logo-help">
                <small id="branding-logo-help">PNG, JPEG o WebP; máximo 5 MB. Se acepta un logo cuadrado o apaisado. La vista pública conserva la imagen completa.</small>
                @error('logo')<span class="hk-field-errors">{{ $message }}</span>@enderror
            </div>
            <div class="hk-form-actions">
                <button class="hk-button" type="submit">Guardar logo</button>
                <button class="hk-secondary" type="submit" form="restore-branding-logo" @disabled(! $logo['configured'])>Restaurar logo original</button>
            </div>
        </form>
        <form id="restore-branding-logo" method="post" action="{{ route('housekeeping.settings.branding.logo.restore') }}">@csrf</form>
    </section>

    <section class="hk-panel hk-branding-section" aria-labelledby="branding-hero-title">
        <div class="hk-branding-heading">
            <div>
                <h2 id="branding-hero-title">Imagen principal del inicio</h2>
                <p>Esta imagen aparece a la derecha del texto de bienvenida en la página de inicio.</p>
            </div>
            <span class="hk-branding-state">{{ $hero['custom'] ? 'Personalizada' : 'Original' }}</span>
        </div>
        <div class="hk-branding-preview hk-branding-preview--hero" style="--shop-reference:url('{{ asset('images/shop-reference.png') }}')">
            <div class="hk-branding-hero-image">
                @if ($hero['custom'])
                    <img src="{{ $hero['url'] }}" alt="Imagen principal actualmente utilizada">
                @else
                    <span class="hk-branding-hero-original" role="img" aria-label="Recorte original del inicio"></span>
                @endif
            </div>
            <span class="hk-branding-hero-copy">Tu tienda de <strong>anime</strong> y cultura geek</span>
        </div>
        @if ($hero['missing'])
            <p class="hk-branding-warning" role="status">El archivo guardado no está disponible. La tienda muestra la imagen original.</p>
        @endif
        <p class="hk-help">La imagen se adapta con recorte centrado. En pantallas pequeñas, el diseño actual puede ocultar el área decorativa para priorizar el texto.</p>
        <form class="hk-branding-form" method="post" enctype="multipart/form-data" action="{{ route('housekeeping.settings.branding.hero') }}">
            @csrf
            <div class="hk-field">
                <label for="branding-hero">Seleccionar imagen principal</label>
                <input id="branding-hero" name="hero" type="file" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" required aria-describedby="branding-hero-help">
                <small id="branding-hero-help">PNG, JPEG o WebP; máximo 8 MB; formato horizontal entre 1,2:1 y 2,2:1. Recomendado: 1600 × 900 px o más.</small>
                @error('hero')<span class="hk-field-errors">{{ $message }}</span>@enderror
            </div>
            <div class="hk-form-actions">
                <button class="hk-button" type="submit">Guardar imagen principal</button>
                <button class="hk-secondary" type="submit" form="restore-branding-hero" @disabled(! $hero['configured'])>Restaurar imagen original</button>
            </div>
        </form>
        <form id="restore-branding-hero" method="post" action="{{ route('housekeeping.settings.branding.hero.restore') }}">@csrf</form>
    </section>
</div>
@endsection
