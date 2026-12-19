@extends('housekeeping.layout')
@section('content')
<div class="hk-page-heading"><p>HOUSEKEEPING</p><h1>Resumen administrativo</h1><span>Consulta tu tienda y accede a los módulos de gestión.</span></div>
<section class="hk-install-card" data-housekeeping-install hidden aria-labelledby="hk-install-title">
    <span class="hk-install-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/></svg></span>
    <div class="hk-install-copy"><h2 id="hk-install-title">Lleva Housekeeping en tu teléfono</h2><p>Accede rápidamente a pedidos, inventario y clientes</p><div class="hk-install-guidance" data-install-guidance hidden><p data-install-help></p><ol data-ios-steps hidden><li>Abre Housekeeping en Safari.</li><li>Pulsa <strong>Compartir</strong>.</li><li>Selecciona <strong>Añadir a pantalla de inicio</strong>.</li><li>Confirma la instalación.</li></ol></div><p class="hk-install-status" data-install-status role="status" hidden></p></div>
    <div class="hk-install-actions"><button class="hk-button" type="button" data-install-button>Instalar Housekeeping</button><button class="hk-install-dismiss" type="button" data-install-dismiss aria-label="Cerrar aviso de instalación">Ahora no</button></div>
</section>
<div class="hk-stats">@foreach($stats as $label => $count)<div class="hk-stat"><span>{{ $label }}</span><strong>{{ number_format($count, 0, ',', '.') }}</strong><small>Datos actuales</small></div>@endforeach</div>
<section aria-labelledby="hk-modules-title"><h2 id="hk-modules-title">Módulos de administración</h2><div class="hk-modules">@foreach($modules as $slug => $label)<a class="hk-module-card" href="{{ \App\Http\Controllers\HousekeepingController::moduleUrl($slug) }}"><span class="hk-module-icon"><x-store.icon name="{{ $slug === 'configuracion' ? 'gear' : 'cube' }}"/></span><h3>{{ $label }}</h3><p>{{ $slug === 'cupones' ? 'Administra descuentos y consulta sus reservas y usos.' : ($slug === 'gift-cards' ? 'Genera lotes e imprime tarjetas oficiales; las nuevas quedan pendientes de activación.' : ($slug === 'configuracion' ? 'Actualiza el contacto y las imágenes públicas de la tienda.' : (in_array($slug, ['productos', 'categorias', 'pedidos', 'clientes']) ? 'Consulta y administra la tienda.' : 'Estructura preparada para la próxima etapa.'))) }}</p><span class="hk-module-link">Abrir módulo →</span></a>@endforeach</div></section>
@endsection
@push('scripts')
    @vite('resources/js/housekeeping-install.js')
@endpush
