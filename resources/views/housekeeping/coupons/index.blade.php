@extends('housekeeping.layout', ['module' => 'cupones'])
@section('title', 'Cupones | Housekeeping')
@section('content')
<div class="hk-toolbar"><div class="hk-page-heading"><p>HOUSEKEEPING / VENTAS</p><h1>Cupones</h1><span>Usos por correo verificado; las reservas inciertas permanecen protegidas.</span></div><a class="hk-button" href="{{ route('housekeeping.coupons.create') }}">Crear cupón</a></div>
<div class="hk-table-wrap"><table class="hk-table"><thead><tr><th>Código</th><th>Descuento</th><th>Estado</th><th>Usos confirmados</th><th>Reservas protegidas</th><th>Disponibles</th><th>Vigencia</th><th></th></tr></thead><tbody>
@forelse($coupons as $coupon)<tr><td><strong>{{ $coupon->code }}</strong></td><td>{{ $coupon->discount_percent }}%</td><td>{{ $coupon->is_active ? 'Activo' : 'Inactivo' }}</td><td>{{ $coupon->confirmed_uses }}</td><td>{{ $coupon->protected_uses }}</td><td>{{ max(0, $coupon->max_uses - $coupon->confirmed_uses - $coupon->protected_uses) }} / {{ $coupon->max_uses }}</td><td>{{ $coupon->starts_at?->format('d/m/Y H:i') ?? 'Desde ahora' }}<br>{{ $coupon->expires_at?->format('d/m/Y H:i') ?? 'Sin vencimiento' }}</td><td><div class="hk-row-actions"><a href="{{ route('housekeeping.coupons.edit', $coupon) }}">Editar</a><a href="{{ route('housekeeping.coupons.history', $coupon) }}">Historial</a></div></td></tr>@empty<tr><td colspan="8">Todavía no hay cupones.</td></tr>@endforelse
</tbody></table></div><x-housekeeping.pagination :paginator="$coupons"/>
<p class="hk-help">La verificación confirma control del correo, no identidad civil. Un cliente puede tener más de una dirección de correo.</p>
@endsection
