@props(['order'])
<dl class="order-totals"><div><dt>Subtotal</dt><dd><x-store.price :amount="$order->subtotal"/></dd></div>@if($order->shipping_carrier || $order->shipping_payment_method === \App\Models\Order::SHIPPING_PAYMENT_ON_DELIVERY)<div><dt>Empresa de transporte</dt><dd>{{ $order->shipping_carrier_label }}</dd></div>@endif<div><dt>Envío</dt><dd>
    @if($order->shipping_payment_method === \App\Models\Order::SHIPPING_PAYMENT_ON_DELIVERY)
        Por pagar
    @else
        <x-store.price :amount="$order->shipping_cost"/>
    @endif
</dd></div><div><dt>{{ $order->coupon_code ? 'Descuento ('.$order->coupon_code.')' : 'Descuentos' }}</dt><dd>−<x-store.price :amount="$order->discount_total"/></dd></div><div class="order-grand-total"><dt>{{ $order->shipping_payment_method === \App\Models\Order::SHIPPING_PAYMENT_ON_DELIVERY ? 'Importe de productos en Shop D. Nakama' : 'Total' }}</dt><dd><x-store.price :amount="$order->total"/></dd></div></dl>
@if($order->shipping_payment_method === \App\Models\Order::SHIPPING_PAYMENT_ON_DELIVERY)<p>El costo del transporte no está incluido. Se paga directamente a la empresa transportista al recibir o retirar el pedido.</p>@endif
