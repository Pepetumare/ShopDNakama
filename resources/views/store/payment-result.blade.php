@extends('layouts.store')
@section('title', 'Estado del pago | Shop D. Nakama')
@section('content')
<div class="shop-container cart-page"><div class="account-empty">
    <h1>{{ $result === 'failure' ? 'No se completó el pago' : 'Estamos confirmando tu pago' }}</h1>
    <p>El estado definitivo depende de la verificación financiera de Mercado Pago, no de esta página.</p>
    @if($order && $order->shipping_payment_method === \App\Models\Order::SHIPPING_PAYMENT_ON_DELIVERY)
        <h2>Pedido {{ $order->number }}</h2>
        <dl class="account-order-details"><div><dt>Empresa de transporte</dt><dd>{{ $order->shipping_carrier_label }}</dd></div><div><dt>Modalidad</dt><dd>Envío por pagar</dd></div><div><dt>Importe de productos pagado o por pagar a Shop D. Nakama</dt><dd><x-store.price :amount="$order->total"/></dd></div></dl>
        <p>El costo del transporte se cobra por separado en destino y no está incluido en el pago de los productos.</p>
    @endif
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
