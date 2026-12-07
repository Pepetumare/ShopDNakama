<?php

namespace Tests\Feature;

use App\Mail\TransactionalMail;
use App\Models\CheckoutAttempt;
use App\Models\Coupon;
use App\Models\CouponEmailVerification;
use App\Models\CouponRedemption;
use App\Models\CouponRedemptionEvent;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CouponIdentity;
use App\Services\CouponPricing;
use App\Services\CouponService;
use App\Services\MercadoPagoService;
use App\Services\StockReservations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\StoreTestCase;

class CouponTest extends StoreTestCase
{
    public function test_cart_estimates_coupon_from_server_prices_without_reserving_capacity(): void
    {
        $product = $this->product(['price' => 20000, 'stock' => 5]);
        $this->post('/carrito', ['product_id' => $product->id, 'quantity' => 1]);
        Coupon::create(['code' => 'SHOPDNAKAMA', 'discount_percent' => 25, 'max_uses' => 10, 'is_active' => true]);

        $this->from('/carrito')->post(route('cart.coupon'), ['code' => ' shopdnakama '])
            ->assertRedirect('/carrito')->assertSessionHas('coupon-status');
        $this->get('/carrito')->assertOk()->assertSee('Descuento (SHOPDNAKAMA)')->assertSee('Cupón aplicado. Completa la verificación');
        $this->assertDatabaseCount('coupon_redemptions', 0);
    }

    public function test_coupon_messages_distinguish_unknown_expired_and_exhausted_codes(): void
    {
        $product = $this->product(['price' => 10000]);
        $this->post('/carrito', ['product_id' => $product->id, 'quantity' => 1]);
        Coupon::create(['code' => 'EXPIRED', 'discount_percent' => 10, 'max_uses' => 3, 'is_active' => true, 'expires_at' => now()->subDay()]);
        Coupon::create(['code' => 'FULL', 'discount_percent' => 10, 'max_uses' => 1, 'is_active' => true]);
        Coupon::create(['code' => 'USED', 'discount_percent' => 10, 'max_uses' => 3, 'is_active' => true]);
        Coupon::create(['code' => 'DISABLED', 'discount_percent' => 10, 'max_uses' => 3, 'is_active' => false]);
        $identity = app(CouponIdentity::class)->emailHash('nakama@example.test');
        CouponRedemption::create(['coupon_id' => Coupon::where('code', 'FULL')->value('id'), 'identity_hash' => str_repeat('a', 64),
            'checkout_attempt_id' => $this->createAttempt('full'), 'status' => CouponRedemption::CONSUMED, 'reserved_at' => now(), 'confirmed_at' => now()]);
        CouponRedemption::create(['coupon_id' => Coupon::where('code', 'USED')->value('id'), 'identity_hash' => $identity,
            'checkout_attempt_id' => $this->createAttempt('used'), 'status' => CouponRedemption::CONSUMED, 'reserved_at' => now(), 'confirmed_at' => now()]);

        foreach ([['MISSING', 'El código ingresado no es válido.'], ['DISABLED', 'El código ingresado no es válido.'], ['EXPIRED', 'Este cupón ha vencido.'],
            ['FULL', 'Este código de descuento ha alcanzado su límite de usos.']] as [$code, $message]) {
            $this->from('/carrito')->post(route('cart.coupon'), ['code' => $code])->assertRedirect('/carrito')->assertSessionHas('coupon-error', $message);
        }
        $assessment = app(CouponService::class)->assess(Coupon::where('code', 'USED')->firstOrFail(), collect(), $identity);
        $this->assertSame('Este cupón ya fue utilizado por este cliente.', $assessment['message']);
    }

    public function test_housekeeping_can_create_normalized_coupons_but_regular_users_cannot(): void
    {
        $payload = ['code' => ' shop-d nakama ', 'discount_percent' => 25, 'max_uses' => 10, 'is_active' => 1];
        $this->actingAs(User::factory()->create())->post(route('housekeeping.coupons.store'), $payload)->assertForbidden();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('housekeeping.coupons.store'), $payload)->assertSessionHasErrors('code');
        $payload['code'] = ' shopdnakama ';
        $this->post(route('housekeeping.coupons.store'), $payload)->assertRedirect();
        $this->assertDatabaseHas('coupons', ['code' => 'SHOPDNAKAMA', 'discount_percent' => 25, 'max_uses' => 10]);
        $coupon = Coupon::where('code', 'SHOPDNAKAMA')->firstOrFail();
        $this->get(route('housekeeping.dashboard'))->assertOk()->assertSee(route('housekeeping.coupons.index'));
        $this->get(route('housekeeping.coupons.index'))->assertOk()->assertSee('SHOPDNAKAMA');
        $this->get(route('housekeeping.coupons.edit', $coupon))->assertOk()->assertSee('Editar cupón');
        $this->get(route('housekeeping.coupons.history', $coupon))->assertOk()->assertSee('Historial de SHOPDNAKAMA');
    }

    public function test_admin_cannot_reduce_capacity_below_confirmed_and_protected_uses(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $coupon = Coupon::create(['code' => 'HISTORY', 'discount_percent' => 10, 'max_uses' => 3, 'is_active' => true]);
        foreach ([CouponRedemption::CONSUMED, CouponRedemption::RESERVED, CouponRedemption::REVIEW_REQUIRED] as $index => $state) {
            CouponRedemption::create(['coupon_id' => $coupon->id, 'identity_hash' => hash('sha256', (string) $index),
                'checkout_attempt_id' => $this->createAttempt('attempt'.($index + 1)), 'status' => $state, 'reserved_at' => now()]);
        }
        $payload = ['code' => $coupon->code, 'discount_percent' => 15, 'max_uses' => 2, 'is_active' => 1];
        $this->actingAs($admin)->put(route('housekeeping.coupons.update', $coupon), $payload)->assertSessionHasErrors('max_uses');
        $payload['max_uses'] = 3;
        $this->put(route('housekeeping.coupons.update', $coupon), $payload)->assertRedirect();
        $this->assertSame(15, $coupon->fresh()->discount_percent);
        $this->assertSame(3, $coupon->fresh()->max_uses);
        $this->assertDatabaseHas('coupon_admin_events', ['coupon_id' => $coupon->id, 'event' => 'updated']);
    }

    public function test_coupon_preference_items_sum_exactly_to_discounted_clp_total(): void
    {
        $first = $this->product(['price' => 999]);
        $second = $this->product(['name' => 'Manga dos', 'price' => 7001]);
        $order = new Order(['subtotal' => 23001, 'discount_total' => 5750, 'total' => 17251, 'coupon_percent' => 25]);
        $order->setRelation('items', collect([
            new OrderItem(['id' => 2, 'product_id' => $first->id, 'product_name' => 'Manga uno', 'quantity' => 2, 'unit_price' => 999]),
            new OrderItem(['id' => 3, 'product_id' => $second->id, 'product_name' => 'Manga dos', 'quantity' => 3, 'unit_price' => 7001]),
        ]));

        $items = app(CouponPricing::class)->preferenceItems($order);
        $this->assertSame(17251, array_sum(array_map(fn ($item) => $item['quantity'] * $item['unit_price'], $items)));
        $this->assertSame(5, array_sum(array_column($items, 'quantity')));
        $this->assertNotEmpty($items);
        $this->assertTrue(collect($items)->every(fn ($item) => $item['unit_price'] > 0 && $item['currency_id'] === 'CLP'));
    }

    public function test_mercado_pago_preference_uses_discounted_product_items_and_zero_shipping(): void
    {
        $product = $this->product(['price' => 20000]);
        $coupon = Coupon::create(['code' => 'MP25', 'discount_percent' => 25, 'max_uses' => 3, 'is_active' => true]);
        $order = Order::create(['customer_name' => 'Nakama', 'customer_email' => 'buyer@example.test', 'status' => 'pending',
            'payment_status' => 'pending', 'payment_method' => 'mercadopago', 'subtotal' => 20000, 'shipping_cost' => 0,
            'shipping_payment_method' => Order::SHIPPING_PAYMENT_ON_DELIVERY, 'discount_total' => 5000, 'total' => 15000,
            'coupon_id' => $coupon->id, 'coupon_code' => $coupon->code, 'coupon_percent' => 25]);
        $order->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 1, 'unit_price' => 20000, 'line_total' => 20000]);
        app(StockReservations::class)->reserve($order, [['product_id' => $product->id, 'quantity' => 1]]);
        config(['app.url' => 'https://shop.test', 'services.mercadopago.access_token' => 'test-only-token']);
        Http::fake(['api.mercadopago.com/checkout/preferences' => Http::response(['id' => 'coupon-pref', 'init_point' => 'https://www.mercadopago.cl/checkout/coupon-pref'], 201)]);

        $result = app(MercadoPagoService::class)->createPreference($order->load('items'));

        $this->assertSame(['id' => 'coupon-pref', 'url' => 'https://www.mercadopago.cl/checkout/coupon-pref'], $result);
        Http::assertSent(function ($request) use ($product) {
            $payload = $request->data();

            return str_contains($request->url(), '/checkout/preferences')
                && array_sum(array_map(fn ($item) => $item['quantity'] * $item['unit_price'], $payload['items'])) === 15000
                && $payload['items'][0]['id'] === (string) $product->id
                && (float) $payload['shipments']['cost'] === 0.0;
        });
    }

    public function test_guest_otp_is_sent_through_encrypted_transactional_outbox_and_is_session_bound(): void
    {
        Mail::fake();
        $product = $this->product(['price' => 10000]);
        $this->post('/carrito', ['product_id' => $product->id, 'quantity' => 1]);
        Coupon::create(['code' => 'GUEST25', 'discount_percent' => 25, 'max_uses' => 10, 'is_active' => true]);
        $this->post(route('cart.coupon'), ['code' => 'GUEST25']);
        $this->get('/checkout')->assertOk();
        $attempt = CheckoutAttempt::latest('id')->firstOrFail();
        $this->post(route('checkout.coupon.send'), ['attempt' => $attempt->token, 'customer_email' => 'buyer@example.test'])->assertSessionHas('coupon-otp-status');
        $otp = null;
        Mail::assertSent(TransactionalMail::class, function ($mail) use (&$otp) {
            if ($mail->kind === 'coupon_email_otp') {
                $otp = $mail->data['otp'];

                return true;
            }

            return false;
        });
        $this->assertNotNull($otp);
        $this->assertDatabaseMissing('coupon_email_verifications', ['code_hash' => $otp]);
        $this->post(route('checkout.coupon.verify'), ['attempt' => $attempt->token, 'customer_email' => 'other@example.test', 'coupon_otp' => $otp])->assertSessionHasErrors('coupon_otp');
        $this->post(route('checkout.coupon.verify'), ['attempt' => $attempt->token, 'customer_email' => 'buyer@example.test', 'coupon_otp' => $otp])->assertSessionHas('coupon-otp-status');
        $this->post(route('checkout.coupon.verify'), ['attempt' => $attempt->token, 'customer_email' => 'buyer@example.test', 'coupon_otp' => $otp])->assertSessionHasErrors('coupon_otp');
    }

    public function test_guest_otp_limits_failed_attempts_and_expires(): void
    {
        Mail::fake();
        $product = $this->product(['price' => 10000]);
        $this->post('/carrito', ['product_id' => $product->id, 'quantity' => 1]);
        Coupon::create(['code' => 'LIMIT10', 'discount_percent' => 10, 'max_uses' => 10, 'is_active' => true]);
        $this->post(route('cart.coupon'), ['code' => 'LIMIT10']);
        $this->get('/checkout')->assertOk();
        $attempt = CheckoutAttempt::latest('id')->firstOrFail();
        $this->post(route('checkout.coupon.send'), ['attempt' => $attempt->token, 'customer_email' => 'otp@example.test']);
        $otp = null;
        Mail::assertSent(TransactionalMail::class, function ($mail) use (&$otp) {
            if ($mail->kind === 'coupon_email_otp') {
                $otp = $mail->data['otp'];

                return true;
            }

            return false;
        });
        foreach (range(1, 5) as $_) {
            $this->post(route('checkout.coupon.verify'), ['attempt' => $attempt->token, 'customer_email' => 'otp@example.test', 'coupon_otp' => '000000'])
                ->assertSessionHasErrors('coupon_otp');
        }
        $this->post(route('checkout.coupon.verify'), ['attempt' => $attempt->token, 'customer_email' => 'otp@example.test', 'coupon_otp' => $otp])
            ->assertSessionHasErrors('coupon_otp');
        $this->assertSame(5, CouponEmailVerification::latest('id')->value('attempts'));
    }

    public function test_expired_guest_otp_cannot_verify_the_checkout_email(): void
    {
        Mail::fake();
        $product = $this->product(['price' => 10000]);
        $this->post('/carrito', ['product_id' => $product->id, 'quantity' => 1]);
        Coupon::create(['code' => 'EXPIRE10', 'discount_percent' => 10, 'max_uses' => 10, 'is_active' => true]);
        $this->post(route('cart.coupon'), ['code' => 'EXPIRE10']);
        $this->get('/checkout')->assertOk();
        $attempt = CheckoutAttempt::latest('id')->firstOrFail();
        $this->post(route('checkout.coupon.send'), ['attempt' => $attempt->token, 'customer_email' => 'expiry@example.test']);
        $otp = null;
        Mail::assertSent(TransactionalMail::class, function ($mail) use (&$otp) {
            if ($mail->kind === 'coupon_email_otp') {
                $otp = $mail->data['otp'];

                return true;
            }

            return false;
        });
        $this->travel(11)->minutes();
        $this->post(route('checkout.coupon.verify'), ['attempt' => $attempt->token, 'customer_email' => 'expiry@example.test', 'coupon_otp' => $otp])
            ->assertSessionHasErrors('coupon_otp');
        $this->assertNull(CouponEmailVerification::latest('id')->value('verified_at'));
    }

    public function test_verified_guest_coupon_checkout_reserves_one_use_and_creates_discounted_order(): void
    {
        Mail::fake();
        $product = $this->product(['price' => 20000, 'stock' => 5]);
        $this->post('/carrito', ['product_id' => $product->id, 'quantity' => 1]);
        Coupon::create(['code' => 'GUEST25', 'discount_percent' => 25, 'max_uses' => 1, 'is_active' => true]);
        $this->post(route('cart.coupon'), ['code' => 'GUEST25']);
        $this->get('/checkout')->assertOk();
        $attempt = CheckoutAttempt::latest('id')->firstOrFail();
        $this->post(route('checkout.coupon.send'), ['attempt' => $attempt->token, 'customer_email' => 'buyer@example.test']);
        $otp = null;
        Mail::assertSent(TransactionalMail::class, function ($mail) use (&$otp) {
            if ($mail->kind === 'coupon_email_otp') {
                $otp = $mail->data['otp'];

                return true;
            }

            return false;
        });
        $this->post(route('checkout.coupon.verify'), ['attempt' => $attempt->token, 'customer_email' => 'buyer@example.test', 'coupon_otp' => $otp]);
        config(['app.url' => 'https://shop.test']);
        $provider = \Mockery::mock(MercadoPagoService::class);
        $provider->shouldReceive('createPreference')->once()->andReturn(['id' => 'fake-pref', 'url' => 'https://www.mercadopago.cl/fake-pref']);
        $this->app->instance(MercadoPagoService::class, $provider);
        $this->post(route('checkout.store'), ['attempt' => $attempt->token, 'customer_name' => 'Nakama',
            'customer_email' => 'buyer@example.test', 'customer_phone' => '123456', 'shipping_address_line1' => 'Calle 1',
            'shipping_city' => 'Santiago', 'shipping_region' => 'RM', 'shipping_carrier' => 'starken', 'delivery_type' => 'despacho'])
            ->assertRedirect('https://www.mercadopago.cl/fake-pref');
        $order = Order::latest('id')->firstOrFail();
        $this->assertSame('20000.00', $order->subtotal);
        $this->assertSame('5000.00', $order->discount_total);
        $this->assertSame('15000.00', $order->total);
        $this->assertSame('0.00', $order->shipping_cost);
        $this->assertSame('GUEST25', $order->coupon_code);
        $this->assertDatabaseHas('coupon_redemptions', ['order_id' => $order->id, 'status' => CouponRedemption::RESERVED]);
        $redemption = CouponRedemption::where('order_id', $order->id)->firstOrFail();
        $this->assertTrue(app(CouponService::class)->consumeForApprovedOrder($order));
        $this->assertTrue(app(CouponService::class)->consumeForApprovedOrder($order));
        $this->assertSame(1, CouponRedemptionEvent::where('coupon_redemption_id', $redemption->id)->where('event', 'consumed')->count());
        $this->assertDatabaseHas('coupon_redemptions', ['id' => $redemption->id, 'status' => CouponRedemption::CONSUMED]);
    }

    public function test_registered_checkout_requires_the_verified_account_email_for_a_coupon(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'verified@example.test', 'email_verified_at' => now()]);
        $product = $this->product(['price' => 20000, 'stock' => 4]);
        $this->actingAs($user)->post('/carrito', ['product_id' => $product->id, 'quantity' => 1]);
        Coupon::create(['code' => 'ACCOUNT25', 'discount_percent' => 25, 'max_uses' => 2, 'is_active' => true]);
        $this->post(route('cart.coupon'), ['code' => 'ACCOUNT25'])->assertSessionHas('coupon-status');
        $this->get('/checkout')->assertOk();
        $attempt = CheckoutAttempt::latest('id')->firstOrFail();
        $provider = \Mockery::mock(MercadoPagoService::class);
        $provider->shouldReceive('createPreference')->once()->andReturn(['id' => 'account-pref', 'url' => 'https://www.mercadopago.cl/account-pref']);
        $this->app->instance(MercadoPagoService::class, $provider);
        $payload = ['attempt' => $attempt->token, 'customer_name' => 'Verified buyer', 'customer_phone' => '123456',
            'shipping_address_line1' => 'Calle 2', 'shipping_city' => 'Santiago', 'shipping_region' => 'RM',
            'shipping_carrier' => 'starken', 'delivery_type' => 'despacho'];
        $this->from('/checkout')->post(route('checkout.store'), $payload + ['customer_email' => 'other@example.test'])
            ->assertSessionHasErrors('customer_email');
        $this->post(route('checkout.store'), $payload + ['customer_email' => $user->email])->assertRedirect('https://www.mercadopago.cl/account-pref');
        $order = Order::latest('id')->firstOrFail();
        $this->assertSame($user->email, $order->customer_email);
        $this->assertSame('15000.00', $order->total);
        $this->assertDatabaseHas('coupon_redemptions', ['order_id' => $order->id, 'identity_hash' => app(CouponIdentity::class)->emailHash($user->email)]);
    }

    public function test_unverified_account_cannot_reserve_a_coupon_before_verifying_its_account_email(): void
    {
        $user = User::factory()->create(['email' => 'unverified@example.test', 'email_verified_at' => null]);
        $product = $this->product(['price' => 20000]);
        $this->actingAs($user)->post('/carrito', ['product_id' => $product->id, 'quantity' => 1]);
        Coupon::create(['code' => 'VERIFY25', 'discount_percent' => 25, 'max_uses' => 3, 'is_active' => true]);
        $this->post(route('cart.coupon'), ['code' => 'VERIFY25']);
        $this->get('/checkout')->assertOk();
        $attempt = CheckoutAttempt::latest('id')->firstOrFail();
        $this->post(route('checkout.store'), ['attempt' => $attempt->token, 'customer_name' => 'Nakama',
            'customer_email' => $user->email, 'customer_phone' => '123456', 'shipping_address_line1' => 'Calle 3',
            'shipping_city' => 'Santiago', 'shipping_region' => 'RM', 'shipping_carrier' => 'starken', 'delivery_type' => 'despacho'])
            ->assertSessionHasErrors('customer_email');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('coupon_redemptions', 0);
    }

    public function test_verified_approval_consumes_coupon_once_after_exact_amount_reconciliation(): void
    {
        Mail::fake();
        $product = $this->product(['price' => 20000, 'stock' => 4]);
        $coupon = Coupon::create(['code' => 'PAY25', 'discount_percent' => 25, 'max_uses' => 2, 'is_active' => true]);
        $order = Order::create(['customer_name' => 'Nakama', 'customer_email' => 'buyer@example.test', 'status' => 'pending',
            'payment_status' => 'pending', 'payment_method' => 'mercadopago', 'subtotal' => 20000, 'shipping_cost' => 0,
            'shipping_payment_method' => Order::SHIPPING_PAYMENT_ON_DELIVERY, 'discount_total' => 5000, 'total' => 15000,
            'coupon_id' => $coupon->id, 'coupon_code' => $coupon->code, 'coupon_percent' => 25]);
        $order->forceFill(['mercadopago_preference_id' => 'coupon-pref'])->save();
        $order->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'quantity' => 1, 'unit_price' => 20000, 'line_total' => 20000]);
        $attempt = CheckoutAttempt::create(['order_id' => $order->id, 'token' => str_repeat('e', 64), 'cart_hash' => str_repeat('f', 64), 'state' => CheckoutAttempt::READY]);
        $identity = app(CouponIdentity::class)->emailHash('buyer@example.test');
        $redemption = CouponRedemption::create(['coupon_id' => $coupon->id, 'identity_hash' => $identity, 'checkout_attempt_id' => $attempt->id,
            'order_id' => $order->id, 'status' => CouponRedemption::RESERVED, 'reserved_at' => now()]);
        app(StockReservations::class)->reserve($order, [['product_id' => $product->id, 'quantity' => 1]]);
        $payment = ['id' => '90001', 'status' => 'approved', 'external_reference' => $order->number,
            'currency' => 'CLP', 'amount' => 15000, 'preference_id' => 'coupon-pref', 'approved_at' => now()->utc()->format('Y-m-d\TH:i:s.v\Z')];
        $rejected = $payment;
        $rejected['status'] = 'rejected';
        unset($rejected['approved_at']);
        $refund = $payment;
        $refund['status'] = 'refunded';
        $refund['updated_at'] = now()->utc()->addSeconds(5)->format('Y-m-d\\TH:i:s.v\\Z');
        $this->mock(MercadoPagoService::class)->shouldReceive('getPayment')->times(4)->with('90001')->andReturn($rejected, $payment, $payment, $refund);
        config(['services.mercadopago.webhook_secret' => 'coupon-test-secret']);
        foreach ([['rejected', 'coupon-rejected'], ['approved', 'coupon-approved'], ['approved', 'coupon-duplicate'], ['refunded', 'coupon-refund']] as [$state, $requestId]) {
            $ts = (string) time();
            $signature = hash_hmac('sha256', "id:90001;request-id:$requestId;ts:$ts;", 'coupon-test-secret');
            $this->postJson('/webhooks/mercadopago?type=payment&data.id=90001', [], [
                'x-request-id' => $requestId, 'x-signature' => "ts=$ts,v1=$signature",
            ])->assertOk();
            if ($state === 'rejected') {
                $this->assertSame(CouponRedemption::RESERVED, $redemption->fresh()->status);
                $this->assertSame(0, StockMovement::where('order_id', $order->id)->count());
            }
        }
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertSame(CouponRedemption::CONSUMED, $redemption->fresh()->status);
        $this->assertSame(1, StockMovement::where('order_id', $order->id)->count());
    }

    public function test_coupon_reservation_releases_only_with_positive_not_sent_evidence(): void
    {
        $product = $this->product(['price' => 10000]);
        $coupon = Coupon::create(['code' => 'SAFE10', 'discount_percent' => 10, 'max_uses' => 2, 'is_active' => true]);
        $order = Order::create(['customer_name' => 'Nakama', 'customer_email' => 'buyer@example.test', 'status' => 'pending',
            'payment_status' => 'pending', 'payment_method' => 'mercadopago', 'subtotal' => 10000, 'shipping_cost' => 0,
            'shipping_payment_method' => Order::SHIPPING_PAYMENT_ON_DELIVERY, 'discount_total' => 1000, 'total' => 9000,
            'coupon_id' => $coupon->id, 'coupon_code' => $coupon->code, 'coupon_percent' => 10]);
        $attempt = CheckoutAttempt::create(['order_id' => $order->id, 'token' => str_repeat('d', 64), 'cart_hash' => str_repeat('c', 64), 'state' => CheckoutAttempt::NOT_SENT]);
        $redemption = CouponRedemption::create(['coupon_id' => $coupon->id, 'identity_hash' => str_repeat('e', 64),
            'checkout_attempt_id' => $attempt->id, 'order_id' => $order->id, 'status' => CouponRedemption::RESERVED, 'reserved_at' => now()]);
        app(StockReservations::class)->reserve($order, [['product_id' => $product->id, 'quantity' => 1]]);

        $result = app(StockReservations::class)->recover($order, immediate: true);
        $this->assertSame(1, $result['released']);
        $this->assertSame(CouponRedemption::RELEASED, $redemption->fresh()->status);
        $this->assertDatabaseHas('coupon_redemption_events', ['coupon_redemption_id' => $redemption->id, 'event' => 'released_not_sent']);
        $this->assertDatabaseHas('stock_reservations', ['order_id' => $order->id, 'status' => 'released']);

        $order->forceFill(['mercadopago_preference_id' => 'published-pref'])->save();
        $redemption->refresh();
        $redemption->forceFill(['status' => CouponRedemption::RESERVED, 'released_at' => null])->save();
        DB::table('stock_reservations')->where('order_id', $order->id)->update([
            'status' => 'active', 'expires_at' => now()->addMinutes(15), 'released_at' => null, 'release_reason' => null,
        ]);
        $held = app(StockReservations::class)->recover($order, immediate: true);
        $this->assertSame(0, $held['released']);
        $this->assertNotNull($held['hold']);
        $this->assertSame(CouponRedemption::RESERVED, $redemption->fresh()->status);
    }

    public function test_same_normalized_verified_email_hash_is_shared_across_accounts_and_sessions(): void
    {
        $coupon = Coupon::create(['code' => 'EMAILONCE', 'discount_percent' => 10, 'max_uses' => 5, 'is_active' => true]);
        $identity = app(CouponIdentity::class)->emailHash('Buyer@Example.Test ');
        $this->assertSame($identity, app(CouponIdentity::class)->emailHash('buyer@example.test'));
        $attemptId = $this->createAttempt('identity');
        CouponRedemption::create(['coupon_id' => $coupon->id, 'identity_hash' => $identity, 'checkout_attempt_id' => $attemptId,
            'status' => CouponRedemption::CONSUMED, 'reserved_at' => now(), 'confirmed_at' => now()]);
        $result = app(CouponService::class)->assess($coupon, collect(), app(CouponIdentity::class)->emailHash('BUYER@example.test'));
        $this->assertSame('Este cupón ya fue utilizado por este cliente.', $result['message']);
    }

    private function createAttempt(string $token): int
    {
        return CheckoutAttempt::create(['token' => hash('sha256', $token), 'cart_hash' => str_repeat('b', 64), 'state' => 'draft'])->id;
    }
}
