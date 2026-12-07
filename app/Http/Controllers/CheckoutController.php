<?php

namespace App\Http\Controllers;

use App\Models\CheckoutAttempt;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\CouponService;
use App\Services\GuestOrderAccess;
use App\Services\MercadoPagoService;
use App\Services\PreferenceNotSent;
use App\Services\ShoppingCart;
use App\Services\StockReservations;
use App\Services\TransactionalNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class CheckoutController extends Controller
{
    public function index(Request $request, ShoppingCart $cart, StockReservations $reservations, GuestOrderAccess $access, CouponService $coupons)
    {
        $identity = $this->identity($request);
        [$attempt, $lines] = DB::transaction(function () use ($request, $cart, $reservations, $identity, $coupons) {
            $this->lockIdentity($identity);
            $attempt = $this->attempts($identity)->latest('id')->lockForUpdate()->first();
            $order = $attempt?->order_id ? Order::whereKey($attempt->order_id)->lockForUpdate()->first() : null;
            if ($order && ($this->canResume($attempt, $order, $reservations)
                || $attempt->state !== CheckoutAttempt::NOT_SENT)) {
                // A published or uncertain order must never be replaced by a second order.
                return [$attempt, null];
            }

            $lines = $cart->lines($request);
            if ($lines->isEmpty()) {
                return [null, $lines];
            }
            $lineSnapshot = $lines->map(fn ($line) => [
                'product_id' => $line['product']->id, 'quantity' => $line['quantity'], 'unit_price' => $line['price'],
            ])->all();
            $couponSnapshot = $coupons->cartSnapshot($request, $lines);
            $hash = $this->cartHash($lineSnapshot, $couponSnapshot);
            if ($attempt?->state !== CheckoutAttempt::DRAFT || $attempt->cart_hash !== $hash) {
                if ($attempt?->state === CheckoutAttempt::DRAFT) {
                    $attempt->update(['state' => CheckoutAttempt::FAILED]);
                }
                $attempt = CheckoutAttempt::create(array_merge($identity['columns'], [
                    'token' => bin2hex(random_bytes(32)), 'state' => CheckoutAttempt::DRAFT, 'cart_hash' => $hash,
                ], $couponSnapshot));
            }

            return [$attempt, $lines];
        }, 3);

        if ($lines === null) {
            $token = $request->session()->get('_guest_order_access_token');

            return view('store.checkout', ['attempt' => $attempt, 'lines' => null,
                'orderUrl' => $request->user() ? route('account.orders.show', $attempt->order_id) : $access->sessionUrl($token)]);
        }
        if ($lines->isEmpty()) {
            return to_route('cart.index')->with('cart-warning', 'Agrega productos al carrito para continuar.');
        }

        $couponQuote = $coupons->cartQuote($request, $lines);

        return view('store.checkout', ['attempt' => $attempt, 'lines' => $lines, 'subtotal' => $lines->sum('subtotal'),
            'couponQuote' => $couponQuote, 'payableTotal' => max(0, $lines->sum('subtotal') - $couponQuote['discount_cents'] / 100),
            'shipping' => $this->shippingCost(), 'orderUrl' => null]);
    }

    private function identity(Request $request): array
    {
        if ($request->user()) {
            return ['user_id' => $request->user()->id, 'guest_session_hash' => null,
                'columns' => ['user_id' => $request->user()->id, 'guest_session_hash' => null]];
        }

        $identity = $request->session()->get('_guest_checkout_identity');
        if (! is_string($identity) || ! preg_match('/\A[a-f0-9]{64}\z/', $identity)) {
            $identity = bin2hex(random_bytes(32));
            $request->session()->put('_guest_checkout_identity', $identity);
        }
        $hash = hash('sha256', $identity);

        return ['user_id' => null, 'guest_session_hash' => $hash, 'columns' => ['user_id' => null, 'guest_session_hash' => $hash]];
    }

    private function lockIdentity(array $identity): void
    {
        if ($identity['user_id'] !== null) {
            User::whereKey($identity['user_id'])->lockForUpdate()->firstOrFail();

            return;
        }

        $now = now();
        DB::table('checkout_guest_locks')->insertOrIgnore([
            'session_hash' => $identity['guest_session_hash'], 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('checkout_guest_locks')->where('session_hash', $identity['guest_session_hash'])->lockForUpdate()->firstOrFail();
    }

    private function attempts(array $identity)
    {
        return CheckoutAttempt::query()->when($identity['user_id'] !== null,
            fn ($query) => $query->where('user_id', $identity['user_id']),
            fn ($query) => $query->whereNull('user_id')->where('guest_session_hash', $identity['guest_session_hash']));
    }

    private function shippingCost(): int
    {
        return 0;
    }

    private function cartHash(array $lines, array $coupon = []): string
    {
        $snapshot = [];
        foreach ($lines as $line) {
            $snapshot[$line['product_id']] = [(int) $line['quantity'], (int) round((float) $line['unit_price'] * 100)];
        }
        ksort($snapshot);

        return hash('sha256', json_encode([$this->shippingCost(), $snapshot, $coupon], JSON_THROW_ON_ERROR));
    }

    private function canResume(CheckoutAttempt $attempt, Order $order, StockReservations $reservations): bool
    {
        $rows = $reservations->rows($order);

        return $attempt->state !== CheckoutAttempt::NOT_SENT && $rows->isNotEmpty() && ! $rows->contains(fn ($row) => $row->status === 'released' || $row->status === 'consumed')
            && ($attempt->state !== CheckoutAttempt::READY
                || (filled($order->mercadopago_checkout_url) && $this->isPayable($order) && $rows->every($reservations->isCurrent(...))));
    }

    private function isPayable(Order $order): bool
    {
        return in_array($order->payment_status, ['pending', 'pendiente', 'rejected', 'rechazado', 'cancelled'], true)
            && in_array($order->status, ['pending', 'pendiente'], true);
    }

    public function store(Request $request, MercadoPagoService $mercadoPago, StockReservations $reservations,
        ShoppingCart $cart, GuestOrderAccess $access, CouponService $coupons)
    {
        $identity = $this->identity($request);
        $form = $request->validate([
            'attempt' => 'required|string|regex:/\A[a-f0-9]{64}\z/', 'resume' => 'sometimes|accepted',
        ]);
        $data = isset($form['resume']) ? null : $request->validate([
            'customer_name' => 'required|string|max:255', 'customer_email' => 'required|email|max:255',
            'customer_phone' => 'required|string|max:50', 'shipping_address_line1' => 'required|string|max:255',
            'shipping_city' => 'required|string|max:255', 'shipping_region' => 'required|string|max:255',
            'shipping_carrier' => ['required', 'string', Rule::in(array_keys(Order::SHIPPING_CARRIERS))],
            'delivery_type' => 'required|in:despacho',
        ]);

        [$attempt, $order, $operation] = DB::transaction(function () use ($request, $identity, $data, $form, $reservations, $cart, $access, $coupons) {
            $this->lockIdentity($identity);
            $attempt = $this->attempts($identity)->where('token', $form['attempt'])->lockForUpdate()->firstOrFail();
            $deliveryHash = $data === null ? null : hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
            if ($attempt->order_id) {
                $order = Order::whereKey($attempt->order_id)->lockForUpdate()->firstOrFail();
                if ($deliveryHash !== null && $attempt->delivery_hash !== $deliveryHash) {
                    throw ValidationException::withMessages(['payment' => 'Los datos de entrega cambiaron. El pedido anterior conserva sus datos; revisa ese intento en checkout.']);
                }
                if (! $this->canResume($attempt, $order, $reservations)) {
                    return [$attempt, $order, 'closed'];
                }
                if ($attempt->state === CheckoutAttempt::READY) {
                    return [$attempt, $order, 'reuse'];
                }
                if (($attempt->state === CheckoutAttempt::SENDING && $attempt->updated_at->gt(now()->subMinutes(2)))
                    || $attempt->lookup_at?->gt(now()->subSeconds(30))) {
                    return [$attempt, $order, 'wait'];
                }
                $attempt->update(['state' => CheckoutAttempt::UNCERTAIN, 'lookup_at' => now()]);

                return [$attempt, $order, 'lookup'];
            }
            if ($attempt->state !== CheckoutAttempt::DRAFT || $data === null) {
                throw ValidationException::withMessages(['attempt' => 'Vuelve al checkout para iniciar un intento vigente.']);
            }

            $coupon = null;
            $couponIdentityHash = null;
            if ($attempt->coupon_id) {
                $couponIdentityHash = $coupons->identityHashForCheckout($request, $data['customer_email']);
                if (! $request->user()) {
                    $coupons->consumeGuestVerification($attempt, $request, $data['customer_email']);
                }
            }

            $quantities = $cart->checkoutQuantities($request);
            if (! $quantities) {
                throw ValidationException::withMessages(['cart' => 'Tu carrito está vacío.']);
            }
            $normalized = [];
            foreach ($quantities as $productId => $quantity) {
                if (filter_var($productId, FILTER_VALIDATE_INT) === false || (int) $productId < 1
                    || filter_var($quantity, FILTER_VALIDATE_INT) === false || (int) $quantity < 1) {
                    throw ValidationException::withMessages(['cart' => 'El carrito contiene cantidades inválidas. Revisa tus productos.']);
                }
                $normalized[(int) $productId] = (int) $quantity;
            }
            ksort($normalized);
            $products = Product::visible()->whereKey(array_keys($normalized))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($products->count() !== count($normalized)) {
                throw ValidationException::withMessages(['cart' => 'Hay productos que ya no están disponibles. Revisa tu carrito.']);
            }
            $lines = [];
            $subtotal = 0;
            foreach ($normalized as $productId => $quantity) {
                $product = $products->get($productId);
                if ($reservations->available($product, lock: true) < $quantity) {
                    throw ValidationException::withMessages(['cart' => 'Stock insuficiente o producto no disponible. Revisa tu carrito.']);
                }
                $cents = (int) round((float) $product->current_price * 100);
                $subtotal += $cents * $quantity;
                $lines[] = ['product_id' => $product->id, 'product_name' => $product->name,
                    'sku' => $product->sku, 'quantity' => $quantity,
                    'unit_price' => $cents / 100, 'line_total' => $cents * $quantity / 100];
            }
            if ($subtotal <= 0) {
                throw ValidationException::withMessages(['cart' => 'El pedido debe tener un monto mayor a cero.']);
            }
            $couponSnapshot = ['coupon_id' => $attempt->coupon_id, 'coupon_code' => $attempt->coupon_code,
                'coupon_percent' => $attempt->coupon_percent, 'coupon_discount_cents' => (int) ($attempt->coupon_discount_cents ?? 0)];
            if ($attempt->cart_hash !== $this->cartHash($lines, $couponSnapshot)) {
                throw ValidationException::withMessages(['cart' => 'El carrito o el precio cambió. Revisa el nuevo total en checkout.']);
            }

            $discount = 0;
            if ($attempt->coupon_id) {
                // Lock order follows payment reconciliation: sorted products, then coupon capacity.
                $coupon = $coupons->prepareReservation($attempt, $couponIdentityHash, $subtotal, array_sum($normalized));
                $discount = (int) $attempt->coupon_discount_cents;
            }

            unset($data['delivery_type']);
            $order = Order::create(array_merge($data, ['user_id' => $identity['user_id'],
                'shipping_country' => 'Chile', 'status' => 'pending', 'payment_status' => 'pending',
                'payment_method' => 'mercadopago', 'subtotal' => $subtotal / 100,
                'shipping_cost' => $this->shippingCost(), 'shipping_payment_method' => Order::SHIPPING_PAYMENT_ON_DELIVERY,
                'discount_total' => $discount / 100, 'total' => ($subtotal - $discount) / 100,
                'coupon_id' => $coupon?->id, 'coupon_code' => $coupon?->code, 'coupon_percent' => $coupon?->discount_percent]));
            $order->forceFill(['delivery_type' => 'despacho'])->save();
            $order->items()->createMany($lines);
            $reservations->reserve($order, $lines);
            if ($coupon) {
                $coupons->reserveForOrder($coupon, $couponIdentityHash, $attempt, $order, $discount);
            }
            $attempt->update(['order_id' => $order->id, 'delivery_hash' => $deliveryHash, 'state' => CheckoutAttempt::SENDING]);

            $notificationData = [];
            if ($identity['user_id'] === null) {
                $grant = $access->issue($order);
                $request->session()->put('_guest_order_access_token', $grant['token']);
                $notificationData['order_url'] = $grant['url'];
            }
            if (filled($order->customer_email)) {
                app(TransactionalNotifications::class)->queue(
                    'order_pending', $order->customer_email, $notificationData, $order, 'order_pending:'.$order->id
                );
            }

            return [$attempt, $order, 'create'];
        }, 3);

        if ($operation === 'closed') {
            return $this->orderResponse($request, $order)->withErrors(['payment' => 'Este intento ya no admite otro pago.']);
        }
        if ($operation === 'reuse') {
            return redirect()->away($order->mercadopago_checkout_url, 303, ['Cache-Control' => 'no-store']);
        }
        if ($operation === 'wait') {
            return $this->pendingResponse();
        }

        try {
            $preference = $operation === 'create'
                ? $mercadoPago->createPreference($order->load('items'))
                : $mercadoPago->findPreference($order);
            if (! $preference || ! is_string($preference['id'] ?? null) || blank($preference['id'])
                || ! is_string($preference['url'] ?? null) || ! filter_var($preference['url'], FILTER_VALIDATE_URL)
                || parse_url($preference['url'], PHP_URL_SCHEME) !== 'https') {
                return $this->markUncertain($attempt);
            }

            $url = DB::transaction(function () use ($request, $identity, $attempt, $order, $preference, $reservations, $cart) {
                $this->lockIdentity($identity);
                $attempt = $this->attempts($identity)->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if (in_array($attempt->state, [CheckoutAttempt::FAILED, CheckoutAttempt::NOT_SENT], true)
                    || ($locked->mercadopago_preference_id && $locked->mercadopago_preference_id !== $preference['id'])) {
                    return null;
                }
                if ($attempt->state === CheckoutAttempt::READY) {
                    return $this->canResume($attempt, $locked, $reservations) ? $locked->mercadopago_checkout_url : null;
                }

                $rows = $reservations->rows($locked, lock: true);
                $canPay = $this->isPayable($locked) && $rows->isNotEmpty() && $rows->every($reservations->isCurrent(...));
                // Preserve the provider reference for reconciliation even if stock reservation expired.
                $locked->forceFill(['mercadopago_preference_id' => $preference['id'],
                    'mercadopago_checkout_url' => $canPay ? $preference['url'] : null])->save();
                $attempt->update(['state' => CheckoutAttempt::READY]);
                if (! $canPay) {
                    return null;
                }

                $purchased = $locked->items()->orderBy('product_id')->pluck('quantity', 'product_id')->all();
                $cart->clearIfUnchanged($request, $purchased);

                return $locked->mercadopago_checkout_url;
            }, 3);

            return $url ? redirect()->away($url, 303, ['Cache-Control' => 'no-store'])
                : $this->orderResponse($request, $order)->withErrors(['payment' => 'La reserva ya no está vigente. Revisa el estado del pedido.']);
        } catch (PreferenceNotSent $exception) {
            if ($operation !== 'create') {
                return $this->pendingResponse();
            }
            DB::transaction(function () use ($attempt, $order, $reservations) {
                $failed = CheckoutAttempt::whereKey($attempt->id)->where('state', CheckoutAttempt::SENDING)
                    ->update(['state' => CheckoutAttempt::NOT_SENT]);
                if ($failed) {
                    $reservations->releaseUnpublished($order);
                }
            }, 3);

            return to_route('checkout')->withErrors(['payment' => 'No se inició el pago. Puedes volver a intentar desde el checkout.']);
        } catch (Throwable $exception) {
            Log::warning('Resultado de preferencia de Mercado Pago incierto', [
                'order_id' => $order->id, 'exception_class' => $exception::class,
            ]);

            return $this->markUncertain($attempt);
        }
    }

    private function orderResponse(Request $request, Order $order)
    {
        return $request->user()
            ? to_route('account.orders.show', $order)
            : ($this->guestOrderUrl($request) ? redirect($this->guestOrderUrl($request)) : to_route('checkout'));
    }

    private function guestOrderUrl(Request $request): ?string
    {
        return app(GuestOrderAccess::class)->sessionUrl($request->session()->get('_guest_order_access_token'));
    }

    private function markUncertain(CheckoutAttempt $attempt)
    {
        CheckoutAttempt::whereKey($attempt->id)->where('state', CheckoutAttempt::SENDING)
            ->update(['state' => CheckoutAttempt::UNCERTAIN]);

        return $this->pendingResponse();
    }

    private function pendingResponse()
    {
        return to_route('checkout')->withErrors(['payment' => 'Estamos verificando el inicio del pago. Usa Recuperar pago para consultar el mismo intento.']);
    }

    public function guestOrder(Request $request, string $token, GuestOrderAccess $access)
    {
        $grant = $access->find($token);
        abort_unless($grant, 404);
        $grant->forceFill(['last_used_at' => now()])->save();

        return response()->view('store.guest-order', ['order' => $grant->order, 'metaRobots' => 'noindex,nofollow,noarchive', 'canonical' => route('home')])
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')->header('Expires', '0')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }

    public function sendCouponCode(Request $request, CouponService $coupons)
    {
        $identity = $this->identity($request);
        abort_if($identity['user_id'] !== null, 404);
        $data = $request->validate(['attempt' => ['required', 'regex:/\A[a-f0-9]{64}\z/'], 'customer_email' => 'required|email|max:255']);
        $attempt = $this->attempts($identity)->where('token', $data['attempt'])->firstOrFail();
        $coupons->sendGuestOtp($attempt, $request, $data['customer_email']);

        return back()->with('coupon-otp-status', 'Solicitamos enviar un código temporal al correo indicado. Puede tardar unos minutos; revisa también la carpeta de correo no deseado.');
    }

    public function verifyCouponCode(Request $request, CouponService $coupons)
    {
        $identity = $this->identity($request);
        abort_if($identity['user_id'] !== null, 404);
        $data = $request->validate(['attempt' => ['required', 'regex:/\A[a-f0-9]{64}\z/'],
            'customer_email' => 'required|email|max:255', 'coupon_otp' => 'required|digits:6']);
        $attempt = $this->attempts($identity)->where('token', $data['attempt'])->firstOrFail();
        $coupons->verifyGuestOtp($attempt, $request, $data['customer_email'], $data['coupon_otp']);

        return back()->with('coupon-otp-status', 'Correo verificado para este intento de compra.');
    }

    public function result(Request $request, GuestOrderAccess $access)
    {
        $externalReference = $request->query('external_reference');
        $order = null;

        if ($request->user() && is_string($externalReference)) {
            $order = Order::where('user_id', $request->user()->id)->where('number', $externalReference)->first();
        } elseif (is_string($token = $request->session()->get('_guest_order_access_token'))) {
            $grant = $access->find($token);
            if ($grant && (! is_string($externalReference) || hash_equals($grant->order->number, $externalReference))) {
                $order = $grant->order;
            }
        }

        return view('store.payment-result', ['result' => $request->route('result'),
            'order' => $order, 'orderUrl' => $request->user() ? null : $access->sessionUrl($request->session()->get('_guest_order_access_token'))]);
    }
}
