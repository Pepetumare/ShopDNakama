@extends('housekeeping.layout')
@section('title', 'Configuración | Housekeeping')
@section('content')
<div class="hk-page-heading"><p>HOUSEKEEPING / CONFIGURACIÓN</p><h1>Contacto y redes</h1><span>Administra la información pública de la tienda.</span></div>
<nav class="hk-settings-links" aria-label="Configuración de la tienda"><a href="{{ route('housekeeping.settings.contact.edit') }}" aria-current="page">Contacto y redes</a><a href="{{ route('housekeeping.settings.branding.edit') }}">Imágenes de la tienda</a></nav>
<form class="hk-panel hk-form hk-contact-settings" method="post" action="{{ route('housekeeping.settings.contact.update') }}">
    @csrf @method('PUT')
    <h2>Ubicación</h2>
    <div class="hk-form-grid">
        <div class="hk-field hk-full"><label for="address">Dirección pública</label><textarea id="address" name="address" maxlength="500" required>{{ old('address', $settings['address']) }}</textarea></div>
        <div class="hk-field hk-full"><label for="map_embed_url">URL de inserción de Google Maps</label><input id="map_embed_url" name="map_embed_url" type="url" value="{{ old('map_embed_url', $settings['map_embed_url']) }}" required><small>Debe ser una URL HTTPS de Google Maps con la ruta /maps/embed. No se acepta código HTML.</small></div>
        <div class="hk-field hk-full"><label for="directions_url">URL de cómo llegar</label><input id="directions_url" name="directions_url" type="url" value="{{ old('directions_url', $settings['directions_url']) }}" required><small>Solo se aceptan enlaces HTTPS de Google Maps.</small></div>
    </div>
    <h2>Redes sociales</h2>
    <div class="hk-form-grid">
        @foreach (['instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok'] as $network => $label)
            <div class="hk-field hk-full"><label for="{{ $network }}_url">URL de {{ $label }}</label><input id="{{ $network }}_url" name="{{ $network }}_url" type="url" value="{{ old($network.'_url', $settings['social_links'][$network]['url']) }}" placeholder="https://{{ $network }}.com/..."><small>El dominio se valida según la red seleccionada.</small></div>
            <label class="hk-checkbox hk-full"><input type="hidden" name="{{ $network }}_enabled" value="0"><input type="checkbox" name="{{ $network }}_enabled" value="1" @checked(old($network.'_enabled', $settings['social_links'][$network]['enabled']))> Mostrar enlace de {{ $label }} en la tienda</label>
        @endforeach
    </div>
    <h2>WhatsApp</h2>
    <div class="hk-form-grid">
        <div class="hk-field"><label for="whatsapp_number">Número con código de país</label><input id="whatsapp_number" name="whatsapp_number" inputmode="numeric" autocomplete="tel" pattern="[1-9][0-9]{7,14}" maxlength="15" value="{{ old('whatsapp_number', $whatsappNumber) }}" placeholder="569XXXXXXXX"><small>Solo dígitos, incluyendo código de país; sin +, espacios ni guiones.</small></div>
        <label class="hk-checkbox"><input type="hidden" name="whatsapp_enabled" value="0"><input type="checkbox" name="whatsapp_enabled" value="1" @checked(old('whatsapp_enabled', $settings['whatsapp_enabled']))> Mostrar WhatsApp en la tienda</label>
    </div>
    <div class="hk-form-actions"><button class="hk-button" type="submit">Guardar configuración</button><a class="hk-secondary" href="{{ route('home') }}#contacto">Ver sección pública</a></div>
</form>
@endsection
