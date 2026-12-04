@extends('layouts.store')
@section('title', 'Seguimiento de pedido | Shop D. Nakama')
@section('content')
<div class="shop-container cart-page">
    <h1>Seguimiento de tu pedido</h1>
    <dl class="account-order-details">
        <div><dt>Número de pedido</dt><dd>{{ $order->number }}</dd></div>
        <div><dt>Estado del pedido</dt><dd>{{ $order->status_label }}</dd></div>
        <div><dt>Estado del pago</dt><dd>{{ in_array($order->payment_status, ['pending', 'pendiente'], true) ? 'Pago en verificación' : $order->payment_status_label }}</dd></div>
    </dl>
    <h2>Productos</h2>
    <x-orders.items :order="$order" />
    <x-orders.totals :order="$order" />
    <a class="shop-button green" href="{{ route('home') }}">Volver a la tienda</a>
</div>
@endsection
