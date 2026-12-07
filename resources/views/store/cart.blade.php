@extends('layouts.store')
@section('title', 'Mi carrito | Shop D. Nakama')
@section('content')
<div class="shop-container cart-page">
    <h1>Mi carrito</h1>
    @if(session('cart-warning'))<p class="cart-stock-warning" role="status">{{ session('cart-warning') }}</p>@endif
    @if($lines->isEmpty())
        <div class="account-empty"><x-store.icon name="cart" size="38"/><h2>Tu carrito está vacío</h2><p>Encuentra tu próximo tesoro nakama.</p><a class="shop-button green" href="{{ route('catalogo') }}">Explorar catálogo</a></div>
    @else
        @php($hasStockIssues = $lines->contains(fn ($line) => $line['stock_issue']))
        <div class="cart-layout">
            <div class="cart-lines">
                @foreach($lines as $line)
                    @php($product = $line['product'])
                    <article class="cart-line">
                        <a href="{{ route('producto.show', $product) }}" class="cart-image"><x-store.image :path="$product->images->first()?->image" :alt="$product->name"/></a>
                        <div class="cart-description">
                            <h2><a href="{{ route('producto.show', $product) }}">{{ $product->name }}</a></h2>
                            <p>Precio: <x-store.price :amount="$line['price']"/></p>
                            @if($line['stock_issue'])<p class="cart-stock-warning" role="alert">Stock insuficiente. Disponibles para compra: {{ $line['available_stock'] }} unidades.</p>@endif
                            <form method="post" action="{{ route('cart.update', $product->id) }}" x-data="{ quantity: {{ $line['quantity'] }} }" class="cart-quantity-form">
                                @csrf @method('PATCH')
                                <label for="quantity-{{ $product->id }}">Cantidad</label>
                                <div class="quantity-control">
                                    <button type="button" @click="quantity = Math.max(1, Number(quantity) - 1)" :disabled="quantity <= 1" aria-label="Disminuir cantidad de {{ $product->name }}">−</button>
                                    <input id="quantity-{{ $product->id }}" type="number" name="quantity" min="1" max="{{ max(1, $line['available_stock']) }}" step="1" required value="{{ $line['quantity'] }}" x-model.number="quantity">
                                    <button type="button" @click="quantity = Math.min({{ max(1, $line['available_stock']) }}, Number(quantity) + 1)" :disabled="quantity >= {{ max(1, $line['available_stock']) }}" aria-label="Aumentar cantidad de {{ $product->name }}">+</button>
                                </div>
                                <button class="shop-button green" type="submit">Actualizar</button>
                            </form>
                            <p>Subtotal: <strong><x-store.price :amount="$line['subtotal']"/></strong></p>
                            <form method="post" action="{{ route('cart.destroy', $product->id) }}">@csrf @method('DELETE')<button class="cart-remove" type="submit" aria-label="Eliminar {{ $product->name }}">Eliminar</button></form>
                        </div>
                    </article>
                @endforeach
            </div>
            <aside class="cart-totals" aria-label="Resumen del carrito">
                <h2>Resumen de tu pedido</h2>
                <form method="post" action="{{ route('cart.coupon') }}" class="coupon-form">
                    @csrf
                    <label for="coupon-code">Código de descuento</label>
                    <div class="coupon-controls"><input id="coupon-code" name="code" value="{{ $couponQuote['code'] ?? old('code') }}" maxlength="64" autocomplete="off" required><button class="shop-button green" type="submit">Verificar</button></div>
                </form>
                @if(session('coupon-status'))<p role="status">{{ session('coupon-status') }}</p>@endif
                @if(session('coupon-error'))<p role="alert">{{ session('coupon-error') }}</p>@endif
                @if($couponQuote['error'])<p role="alert">{{ $couponQuote['error'] }}</p>@endif
                @if($couponQuote['code'])<form method="post" action="{{ route('cart.coupon.remove') }}">@csrf @method('DELETE')@if(!$couponQuote['error'])<p>{{ $couponQuote['message'] }}</p>@endif<button class="cart-remove" type="submit">Quitar cupón</button></form>@endif
                <dl><div><dt>Subtotal</dt><dd><x-store.price :amount="$total"/></dd></div>
                    @if($couponQuote['discount_cents'] > 0)<div><dt>Descuento ({{ $couponQuote['code'] }})</dt><dd>−<x-store.price :amount="$couponQuote['discount_cents'] / 100"/></dd></div>@endif
                    <div><dt>Envío</dt><dd>Por pagar</dd></div><div class="cart-total"><dt>Total a pagar ahora</dt><dd><x-store.price :amount="$payableTotal"/></dd></div></dl>
                <p>El costo del transporte no está incluido en esta compra. Deberás pagarlo directamente a la empresa transportista al recibir o retirar tu pedido.</p>
                @if($hasStockIssues)
                    <p>Reduce las cantidades o elimina los productos sin unidades disponibles antes de continuar.</p>
                    <button class="shop-button red" type="button" disabled>Revisa el stock del carrito</button>
                @else
                    <a class="shop-button red" href="{{ route('checkout') }}">Continuar compra <x-store.icon name="arrow" size="18"/></a>
                @endif
            </aside>
        </div>
    @endif
</div>
@endsection
