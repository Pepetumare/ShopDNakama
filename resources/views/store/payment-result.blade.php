@extends('layouts.store')
@section('title', 'Estado del pago | Shop D. Nakama')
@section('content')
<div class="shop-container cart-page"><div class="account-empty">
    <h1>{{ $result === 'failure' ? 'No se completó el pago' : 'Estamos confirmando tu pago' }}</h1>
    <p>El estado definitivo depende de la verificación financiera de Mercado Pago, no de esta página.</p>
    @if($orderUrl)
        <a class="shop-button green" href="{{ $orderUrl }}">Consultar mi pedido</a>
    @elseif(auth()->check())
        <a class="shop-button green" href="{{ route('account.orders.index') }}">Ver mis pedidos</a>
    @else
        <a class="shop-button green" href="{{ route('checkout') }}">Volver al checkout</a>
    @endif
    <a class="shop-button red" href="{{ route('cart.index') }}">Volver al carrito</a>
</div></div>
@endsection
