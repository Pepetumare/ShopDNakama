@extends('housekeeping.layout', ['module' => 'cupones'])
@section('title', 'Historial '.$coupon->code.' | Housekeeping')
@section('content')
<div class="hk-toolbar"><div class="hk-page-heading"><p>HOUSEKEEPING / CUPONES</p><h1>Historial de {{ $coupon->code }}</h1><span>{{ $coupon->discount_percent }}% · máximo {{ $coupon->max_uses }} usos</span></div><a class="hk-secondary" href="{{ route('housekeeping.coupons.index') }}">Volver a cupones</a></div>
<section class="hk-panel"><h2>Reservas y pedidos</h2><div class="hk-table-wrap"><table class="hk-table"><thead><tr><th>Estado</th><th>Reserva</th><th>Pedido</th><th>Eventos</th></tr></thead><tbody>
@forelse($redemptions as $redemption)<tr><td>{{ [
    \App\Models\CouponRedemption::RESERVED => 'Reservado: pago pendiente o incierto',
    \App\Models\CouponRedemption::CONSUMED => 'Uso confirmado',
    \App\Models\CouponRedemption::RELEASED => 'Liberado con evidencia de no publicación',
    \App\Models\CouponRedemption::REVIEW_REQUIRED => 'Retenido para revisión',
][$redemption->status] ?? 'Estado por revisar' }}</td><td>{{ $redemption->reserved_at?->format('d/m/Y H:i') }}</td><td>@if($redemption->order)<a href="{{ route('housekeeping.orders.show', $redemption->order) }}">{{ $redemption->order->number }}</a>@else Pedido pendiente @endif</td><td>@foreach($redemption->events as $event)<div>{{ $event->created_at?->format('d/m/Y H:i') }} · {{ $event->event }} @if($event->details)<small>{{ json_encode($event->details, JSON_UNESCAPED_UNICODE) }}</small>@endif</div>@endforeach</td></tr>@empty<tr><td colspan="4">Sin reservas todavía.</td></tr>@endforelse
</tbody></table></div><x-housekeeping.pagination :paginator="$redemptions"/></section>
<section class="hk-panel"><h2>Cambios administrativos</h2>@forelse($events as $event)<p>{{ $event->created_at?->format('d/m/Y H:i') }} · {{ $event->event }} · {{ $event->actor?->name ?? 'Sistema' }} @if($event->snapshot)<small>{{ json_encode($event->snapshot, JSON_UNESCAPED_UNICODE) }}</small>@endif</p>@empty<p>Sin cambios registrados.</p>@endforelse<x-housekeeping.pagination :paginator="$events"/></section>
<p class="hk-help">Los identificadores de correo se conservan como hashes HMAC y no se muestran en este historial.</p>
@endsection
