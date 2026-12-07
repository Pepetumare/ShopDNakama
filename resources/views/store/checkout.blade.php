@extends('layouts.store')
@section('title', 'Checkout | Shop D. Nakama')
@section('content')
<div class="shop-container cart-page">
<h1>Finalizar compra</h1>
@if($errors->any())<div role="alert" class="checkout-errors">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form method="post" action="{{ route('checkout.store') }}" class="cart-layout checkout-form" x-data="{ sending: false }" @submit="if (sending) { $event.preventDefault() } else { sending = true }" @pageshow.window="sending = false">@csrf
<input type="hidden" name="attempt" value="{{ $attempt->token }}">
@if($lines === null)
<input type="hidden" name="resume" value="1">
<section class="checkout-fields"><h2>Ya tienes un pedido iniciado</h2>
<p>Recupera el mismo intento para continuar si la reserva sigue vigente.</p>
@if($orderUrl)<a href="{{ $orderUrl }}">Consultar estado del pedido</a>@endif
@if(auth()->check())<a href="{{ route('account.orders.show', $attempt->order_id) }}">Ver pedido en Mi cuenta</a>@endif
</section>
<aside class="cart-totals">
<button class="shop-button red" type="submit" :disabled="sending" x-text="sending ? 'Verificando…' : 'Recuperar pago'">Recuperar pago</button>
</aside>
@else
<section class="checkout-fields"><h2>Datos del cliente</h2>
@unless(auth()->check())
<p>Continúa como invitado, sin crear una cuenta. Recibirás el acceso privado a tu pedido por correo.</p>
<p><a href="{{ route('login') }}">¿Ya tienes cuenta? Inicia sesión</a></p>
@endunless
@foreach(['customer_name' => ['Nombre completo', auth()->user()?->name ?? ''], 'customer_email' => ['Correo electrónico', auth()->user()?->email ?? ''], 'customer_phone' => ['Teléfono', '']] as $field => [$label, $value])
<label for="{{ $field }}">{{ $label }}</label><input id="{{ $field }}" name="{{ $field }}" type="{{ $field === 'customer_email' ? 'email' : ($field === 'customer_phone' ? 'tel' : 'text') }}" value="{{ old($field, $value) }}" maxlength="{{ $field === 'customer_phone' ? 50 : 255 }}" required>
@endforeach
@if($attempt->coupon_id)
<section class="checkout-coupon" aria-labelledby="checkout-coupon-title"><h2 id="checkout-coupon-title">Cupón {{ $attempt->coupon_code }}</h2>
<p>Descuento estimado: <strong><x-store.price :amount="($attempt->coupon_discount_cents ?? 0) / 100"/></strong></p>
@if(!auth()->check())
<p>Para usar este cupón, verifica que tienes acceso al correo de contacto. El código no crea una cuenta.</p>
@if(session('coupon-otp-status'))<p role="status">{{ session('coupon-otp-status') }}</p>@endif
<label for="coupon_otp">Código de seis dígitos</label><input id="coupon_otp" name="coupon_otp" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6">
<div class="coupon-controls"><button class="shop-button green" type="submit" formaction="{{ route('checkout.coupon.send') }}" formnovalidate>Enviar código</button><button class="shop-button green" type="submit" formaction="{{ route('checkout.coupon.verify') }}" formnovalidate>Verificar correo</button></div>
@else
<p>Usaremos el correo verificado de tu cuenta para este cupón.</p>
@endif
</section>
@elseif(!empty($couponQuote['error']))
<p role="alert">{{ $couponQuote['error'] }} <a href="{{ route('cart.index') }}">Volver al carrito para quitarlo o elegir otro cupón.</a></p>
@endif
<h2>Entrega</h2><label for="delivery_type">Tipo de entrega</label><select id="delivery_type" name="delivery_type"><option value="despacho">Despacho a domicilio</option></select>
@foreach(['shipping_address_line1' => 'Dirección', 'shipping_city' => 'Comuna', 'shipping_region' => 'Región'] as $field => $label)
<label for="{{ $field }}">{{ $label }}</label><input id="{{ $field }}" name="{{ $field }}" value="{{ old($field) }}" maxlength="255" required>
@endforeach
<label for="shipping_carrier">Empresa de transporte</label>
<select id="shipping_carrier" name="shipping_carrier" required>
<option value="" disabled @selected(!in_array(old('shipping_carrier'), array_keys(\App\Models\Order::SHIPPING_CARRIERS), true))>Selecciona una empresa</option>
@foreach(\App\Models\Order::SHIPPING_CARRIERS as $value => $label)
<option value="{{ $value }}" @selected(old('shipping_carrier') === $value)>{{ $label }}</option>
@endforeach
</select>
</section><aside class="cart-totals"><h2>Resumen de tu pedido</h2>
@foreach($lines as $line)<p>{{ $line['product']->name }} × {{ $line['quantity'] }} <strong><x-store.price :amount="$line['subtotal']"/></strong></p>@endforeach
<dl><div><dt>Subtotal</dt><dd><x-store.price :amount="$subtotal"/></dd></div>
@if($attempt->coupon_id)<div><dt>Descuento ({{ $attempt->coupon_code }})</dt><dd>−<x-store.price :amount="($attempt->coupon_discount_cents ?? 0) / 100"/></dd></div>@endif
<div><dt>Envío</dt><dd>Por pagar</dd></div><div class="cart-total"><dt>Total a pagar ahora</dt><dd><x-store.price :amount="$payableTotal"/></dd></div></dl>
<p>Envío por pagar: el transporte se cobra por separado en destino y no está incluido en el pago de los productos. La disponibilidad depende de las condiciones del transportista.</p>
<p>Te redirigiremos a Mercado Pago para completar el pago.</p><button class="shop-button red" type="submit" :disabled="sending" x-text="sending ? 'Procesando…' : 'Pagar con Mercado Pago'">Pagar con Mercado Pago</button>
</aside>
@endif
</form></div>
@endsection
