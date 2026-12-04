@extends('account.layout', ['accountTitle' => 'Mi personalizado'])
@section('account-content')
<x-custom-requests.details :custom-request="$customRequest"/>
<x-custom-requests.saved-preview :custom-request="$customRequest" :admin="false"/>
<x-custom-requests.design-assistance :custom-request="$customRequest"/>
@if($customRequest->status !== 'quoted')<x-custom-requests.quote-breakdown :custom-request="$customRequest"/>@endif
<x-custom-requests.payment-status :custom-request="$customRequest"/>
@if($customRequest->order && $customRequest->order->shipping_payment_method === \App\Models\Order::SHIPPING_PAYMENT_ON_DELIVERY)
    <p><strong>Empresa de transporte:</strong> {{ $customRequest->order->shipping_carrier_label }} · Envío por pagar.</p>
@endif
@php($intent = $customRequest->order?->customPaymentIntent)
@php($verifying = $customRequest->order && (in_array($intent?->state, ['sending', 'reconciliation_required'], true) || (! $intent && ! $customRequest->order->mercadopago_preference_id) || $customRequest->order->hasCustomPaymentHold()))
@php($payable = ! $customRequest->order || (in_array($customRequest->order->status, ['pending', 'pendiente'], true) && in_array($customRequest->order->payment_status, ['pending', 'pendiente', 'rejected', 'rechazado', 'cancelled'], true)))
@if($customRequest->status === 'quoted' && (float) $customRequest->quoted_price > 0 && $payable && ! $verifying)
    @php($shippingIsOnDelivery = $customRequest->order ? $customRequest->order->shipping_payment_method === \App\Models\Order::SHIPPING_PAYMENT_ON_DELIVERY : true)
    @php($shipping = $customRequest->order?->shipping_cost ?? 0)
    <h3>Aceptar cotización</h3>
    <dl class="account-order-details"><div><dt>Cotización base</dt><dd><x-store.price :amount="$customRequest->effective_base_quoted_price"/></dd></div>@if($customRequest->design_assistance)<div><dt>Diseño asistido</dt><dd><x-store.price :amount="$customRequest->design_assistance_fee"/></dd></div>@endif<div><dt>Envío</dt><dd>
        @if($shippingIsOnDelivery)
            Por pagar
        @else
            <x-store.price :amount="$shipping"/>
        @endif
    </dd></div><div><dt>{{ $shippingIsOnDelivery ? 'Total a pagar ahora' : 'Total acordado' }}</dt><dd><x-store.price :amount="$customRequest->order?->total ?? $customRequest->quoted_price"/></dd></div></dl>
    @if($shippingIsOnDelivery)<p>El costo del transporte no está incluido. Se paga directamente a la empresa transportista al recibir o retirar el pedido.</p>@endif
    <form method="post" action="{{ route('account.custom-requests.accept', $customRequest) }}" class="checkout-fields">
        @csrf
        @unless($customRequest->order)
        <h3>Datos de despacho</h3>
        <label>Dirección<input name="shipping_address_line1" required maxlength="255" autocomplete="street-address" value="{{ old('shipping_address_line1') }}"></label>
        <label>Comuna / ciudad<input name="shipping_city" required maxlength="255" autocomplete="address-level2" value="{{ old('shipping_city') }}"></label>
        <label>Región<input name="shipping_region" required maxlength="255" autocomplete="address-level1" value="{{ old('shipping_region') }}"></label>
        <label for="shipping_carrier">Empresa de transporte</label>
        <select id="shipping_carrier" name="shipping_carrier" required>
            <option value="" disabled @selected(!in_array(old('shipping_carrier'), array_keys(\App\Models\Order::SHIPPING_CARRIERS), true))>Selecciona una empresa</option>
            @foreach(\App\Models\Order::SHIPPING_CARRIERS as $value => $label)
                <option value="{{ $value }}" @selected(old('shipping_carrier') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <p>Envío por pagar: el transporte se cobra por separado en destino y no está incluido en el pago de los productos. La disponibilidad depende de las condiciones del transportista.</p>
        <label>Teléfono (opcional)<input name="customer_phone" type="tel" maxlength="50" autocomplete="tel" value="{{ old('customer_phone', $customRequest->customer_phone) }}"></label>
        @endunless
        <p>El precio cotizado corresponde al lote completo de {{ $customRequest->quantity }} unidad(es). El pago se confirmará cuando Mercado Pago lo verifique.</p>
        <button class="shop-button" type="submit">Aceptar cotización y pagar</button>
    </form>
@endif
@if($customRequest->status === 'quoted')
    <form method="post" action="{{ route('account.custom-requests.decline', $customRequest) }}">@csrf<button class="shop-button green" type="submit">Rechazar cotización</button></form>
@endif
<p><a class="shop-button green" href="{{ route('account.custom-requests.index') }}">Volver a mis personalizados</a></p>
@endsection
