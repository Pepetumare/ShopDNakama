@extends('housekeeping.layout', ['module' => 'cupones'])
@section('title', ($coupon->exists ? 'Editar ' : 'Crear ').'cupón | Housekeeping')
@section('content')
<div class="hk-page-heading"><p>HOUSEKEEPING / CUPONES</p><h1>{{ $coupon->exists ? 'Editar cupón '.$coupon->code : 'Crear cupón' }}</h1><span>No se pueden borrar cupones; el historial de compras se conserva.</span></div>
@if($coupon->exists)<div class="hk-panel"><p>Confirmados: {{ $usage['consumed'] }} · Reservas protegidas: {{ $usage['protected'] }} · Disponibles: {{ $usage['remaining'] }}</p><a href="{{ route('housekeeping.coupons.history', $coupon) }}">Consultar historial</a></div>@endif
<form class="hk-panel hk-form" method="post" action="{{ $coupon->exists ? route('housekeeping.coupons.update', $coupon) : route('housekeeping.coupons.store') }}">@csrf @if($coupon->exists)@method('PUT')@endif
<div class="hk-form-grid"><div class="hk-field"><label for="code">Código</label><input id="code" name="code" value="{{ old('code', $coupon->code) }}" maxlength="64" required><small>Se guarda en mayúsculas; usa letras, números, guion y guion bajo.</small></div>
<div class="hk-field"><label for="discount_percent">Descuento porcentual</label><input id="discount_percent" name="discount_percent" type="number" min="1" max="99" step="1" value="{{ old('discount_percent', $coupon->discount_percent) }}" required></div>
<div class="hk-field"><label for="max_uses">Máximo de usos</label><input id="max_uses" name="max_uses" type="number" min="1" max="1000000" step="1" value="{{ old('max_uses', $coupon->max_uses) }}" required></div>
<div class="hk-field"><label for="starts_at">Inicio (opcional)</label><input id="starts_at" name="starts_at" type="datetime-local" value="{{ old('starts_at', $coupon->starts_at?->format('Y-m-d\TH:i')) }}"></div>
<div class="hk-field"><label for="expires_at">Vencimiento (opcional)</label><input id="expires_at" name="expires_at" type="datetime-local" value="{{ old('expires_at', $coupon->expires_at?->format('Y-m-d\TH:i')) }}"></div>
<div class="hk-field"><label for="is_active">Estado</label><select id="is_active" name="is_active" required><option value="1" @selected((string)old('is_active', (int)$coupon->is_active)==='1')>Activo</option><option value="0" @selected((string)old('is_active', (int)$coupon->is_active)==='0')>Inactivo</option></select></div></div>
<div class="hk-form-actions"><button class="hk-button" type="submit">Guardar cupón</button><a class="hk-secondary" href="{{ route('housekeeping.coupons.index') }}">Volver</a></div></form>
@endsection
