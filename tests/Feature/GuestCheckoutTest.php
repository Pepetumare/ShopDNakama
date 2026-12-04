<?php

namespace Tests\Feature;

use App\Jobs\SendTransactionalNotification;
use App\Mail\TransactionalMail;
use App\Models\GuestOrderAccessToken;
use App\Models\Order;
use App\Models\Product;
use App\Models\TransactionalNotification;
use App\Models\User;
use App\Services\MercadoPagoService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Tests\StoreTestCase;

class GuestCheckoutTest extends StoreTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.mercadopago.shipping_cost' => 3990]);
        Queue::fake();
    }

    private function details(array $extra = []): array
    {
        return array_merge(['customer_name' => 'Nakama Invitado', 'customer_email' => 'guest@example.test',
            'customer_phone' => '+56912345678', 'shipping_address_line1' => 'Calle 123',
            'shipping_city' => 'Santiago', 'shipping_region' => 'Metropolitana', 'shipping_carrier' => 'starken',
            'delivery_type' => 'despacho'], $extra);
    }

    private function addProduct(int $quantity = 2, array $attributes = []): Product
    {
        $product = $this->product($attributes);
        $this->post('/carrito', ['product_id' => $product->id, 'quantity' => $quantity])->assertRedirect();

        return $product;
    }

    private function attempt(): string
    {
        return $this->get('/checkout')->assertOk()->viewData('attempt')->token;
    }

    private function createGuestOrder(array $details = [], array $preference = ['id' => 'guest-pref', 'url' => 'https://www.mercadopago.cl/guest-test']): Order
    {
        $product = $this->addProduct();
        $attempt = $this->attempt();
        $this->mock(MercadoPagoService::class, fn (MockInterface $mock) => $mock->shouldReceive('createPreference')->once()
            ->andReturn($preference));
        $response = $this->post('/checkout', $this->details($details + ['attempt' => $attempt]));
        $response->assertRedirect($preference['url']);

        return Order::firstOrFail();
    }

    private function notify(Order $order, string $status, string $id): void
    {
        config(['services.mercadopago.webhook_secret' => 'test-secret']);
        $payment = ['id' => $id, 'external_reference' => $order->number, 'status' => $status,
            'amount' => $order->total, 'currency' => 'CLP'];
        $this->mock(MercadoPagoService::class, fn (MockInterface $mock) => $mock->shouldReceive('getPayment')->with($id)->andReturn($payment));
        $ts = (string) time();
        $signature = hash_hmac('sha256', "id:$id;request-id:guest-test;ts:$ts;", 'test-secret');
        $this->postJson('/webhooks/mercadopago?data.id='.$id, ['type' => 'payment', 'data' => ['id' => $id]],
            ['x-request-id' => 'guest-test', 'x-signature' => "ts=$ts,v1=$signature"])->assertOk();
    }

    public function test_guest_creates_unlinked_order_and_receives_private_expiring_tracking_link(): void
    {
        $product = $this->addProduct(2, ['price' => 12990]);
        $attempt = $this->attempt();
        $this->mock(MercadoPagoService::class, function (MockInterface $mock) {
            $mock->shouldReceive('createPreference')->once()->withArgs(fn (Order $order) => $order->user_id === null
                && (float) $order->shipping_cost === 0.0 && $order->shipping_payment_method === Order::SHIPPING_PAYMENT_ON_DELIVERY
                && (float) $order->total === 25980.0 && (float) $order->items->first()->unit_price === 12990.0)
                ->andReturn(['id' => 'guest-one', 'url' => 'https://www.mercadopago.cl/guest-one']);
        });

        $this->post('/checkout', $this->details(['attempt' => $attempt, 'price' => 1, 'total' => 2, 'payment_status' => 'paid']))
            ->assertRedirect('https://www.mercadopago.cl/guest-one');
        $order = Order::firstOrFail();
        $this->assertNull($order->user_id);
        $this->assertSame('starken', $order->shipping_carrier);
        $this->assertSame('Nakama Invitado', $order->customer_name);
        $this->assertDatabaseHas('checkout_attempts', ['order_id' => $order->id, 'user_id' => null]);
        $this->assertDatabaseHas('transactional_notifications', ['order_id' => $order->id, 'type' => 'order_pending']);
        Queue::assertPushed(SendTransactionalNotification::class);
        $notice = TransactionalNotification::where('order_id', $order->id)->firstOrFail();
        $this->assertSame(Order::SHIPPING_PAYMENT_ON_DELIVERY, $notice->payload['shipping_payment_method']);
        $this->assertSame('0.00', (string) $notice->payload['shipping_cost']);
        $this->assertSame('Starken', $notice->payload['shipping_carrier_label']);
        $this->assertSame('25980.00', (string) $notice->payload['total']);
        $htmlMail = (new TransactionalMail('order_pending', $notice->payload))->render();
        $this->assertStringContainsString('Por pagar', $htmlMail);
        $this->assertStringContainsString('Starken', $htmlMail);
        $this->assertStringNotContainsString('@else', $htmlMail);
        $textMail = view('emails.transactional-text', ['kind' => 'order_pending', 'data' => $notice->payload])->render();
        $this->assertStringContainsString('Por pagar', $textMail);
        $this->assertStringContainsString('El transporte se paga directamente a la empresa transportista', $textMail);
        $this->assertStringNotContainsString('@else', $textMail);
        $this->assertStringContainsString('/pedido/consulta/', $notice->payload['order_url']);
        $this->assertSame('https', parse_url($notice->payload['order_url'], PHP_URL_SCHEME));
        $this->assertSame(64, strlen(basename(parse_url($notice->payload['order_url'], PHP_URL_PATH))));
        $this->assertSame(8, $product->fresh()->stock); // Stock remains reserved and is never trusted from the submitted form.
        $this->assertDatabaseHas('stock_reservations', ['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 2, 'status' => 'active']);
        $this->assertDatabaseCount('stock_movements', 0);

        Mail::fake();
        (new SendTransactionalNotification($notice->id))->handle();
        Mail::assertSent(TransactionalMail::class, fn (TransactionalMail $mail) => $mail->kind === 'order_pending'
            && $mail->data['order_url'] === $notice->payload['order_url']);

        $token = session('_guest_order_access_token');
        $this->assertIsString($token);
        $this->get('/checkout/mercadopago/success?external_reference='.$order->number.'&status=approved')
            ->assertOk()->assertSee('Consultar mi pedido')->assertSee('Starken')->assertSee('Envío por pagar')
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store, private');
        $this->assertSame('pending', $order->fresh()->payment_status);
        $page = $this->get(route('guest-orders.show', $token))->assertOk()->assertSee($order->number)
            ->assertSee('Pago en verificación')->assertSee('Manga de prueba')->assertSee('$25.980')->assertSee('Starken')
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->assertSee('noindex,nofollow,noarchive', false)->assertDontSee($order->customer_email);
        $this->assertSame($order->id, $page->original->getData()['order']->id);
    }

    public function test_guest_attempt_is_session_bound_and_same_email_never_links_an_account(): void
    {
        $existing = User::factory()->create(['email' => 'guest@example.test']);
        $product = $this->addProduct(1);
        $attempt = $this->attempt();
        $this->mock(MercadoPagoService::class)->shouldReceive('createPreference')->once()
            ->andReturn(['id' => 'unlinked', 'url' => 'https://www.mercadopago.cl/unlinked']);
        $this->post('/checkout', $this->details(['attempt' => $attempt]))->assertRedirect('https://www.mercadopago.cl/unlinked');
        $order = Order::firstOrFail();
        $token = session('_guest_order_access_token');
        $this->assertNull($order->user_id);
        $this->assertSame(0, $existing->orders()->count());
        $this->assertNotNull($this->get(route('guest-orders.show', $token))->assertOk()->original->getData()['order']);
        $this->actingAs($existing)->get(route('account.orders.show', $order))->assertForbidden();
        auth()->logout();

        $this->flushSession();
        // The emailed opaque token is a bearer link; only checkout attempts are session-bound.
        $this->get(route('guest-orders.show', $token))->assertOk()->assertSee($order->number);
        $this->post('/checkout', $this->details(['attempt' => $attempt]))->assertNotFound();
        $this->assertSame(0, $existing->orders()->count());
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_stock_validation_preserves_guest_cart_and_recomputes_price_on_server(): void
    {
        $product = $this->addProduct(2, ['price' => 15000]);
        $attempt = $this->attempt();
        $this->post('/checkout', ['attempt' => $attempt])
            ->assertSessionHasErrors(['customer_name', 'customer_email', 'customer_phone', 'shipping_address_line1', 'shipping_city', 'shipping_region']);
        $this->assertSame([$product->id => 2], session('cart'));
        $product->update(['stock' => 1]);
        $this->post('/checkout', $this->details(['attempt' => $attempt]))->assertSessionHasErrors('cart');
        $this->assertSame([$product->id => 2], session('cart'));
        $this->assertDatabaseCount('orders', 0);

        $this->patch('/carrito/'.$product->id, ['quantity' => 1]);
        $attempt = $this->attempt();
        $product->update(['price' => 17000]);
        $this->post('/checkout', $this->details(['attempt' => $attempt, 'price' => 1, 'discount_total' => 999999]))
            ->assertSessionHasErrors('cart');
        $this->assertSame([$product->id => 1], session('cart'));
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_repeated_checkout_and_uncertain_preference_recovery_reuse_same_order(): void
    {
        $product = $this->addProduct(1);
        $attempt = $this->attempt();
        $provider = $this->mock(MercadoPagoService::class);
        $provider->shouldReceive('createPreference')->once()->andThrow(new \RuntimeException('simulated timeout'));
        $provider->shouldReceive('findPreference')->once()->andReturn(['id' => 'guest-recovered', 'url' => 'https://www.mercadopago.cl/recovered']);
        $this->post('/checkout', $this->details(['attempt' => $attempt]))->assertRedirect('/checkout');
        $order = Order::firstOrFail();
        $this->assertSame([$product->id => 1], session('cart'));
        $this->assertDatabaseHas('checkout_attempts', ['order_id' => $order->id, 'state' => 'reconciliation_required']);
        $this->post('/checkout', ['attempt' => $attempt, 'resume' => 1])->assertRedirect('https://www.mercadopago.cl/recovered');
        $this->assertNull(session('cart'));
        $this->post('/checkout', ['attempt' => $attempt, 'resume' => 1])->assertRedirect('https://www.mercadopago.cl/recovered');
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('stock_reservations', 1);
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_guest_webhooks_are_idempotent_and_send_follow_up_links(): void
    {
        $product = $this->addProduct(2);
        $attempt = $this->attempt();
        $this->mock(MercadoPagoService::class)->shouldReceive('createPreference')->once()
            ->andReturn(['id' => 'guest-paid-pref', 'url' => 'https://www.mercadopago.cl/guest-paid']);
        $this->post('/checkout', $this->details(['attempt' => $attempt]))->assertRedirect('https://www.mercadopago.cl/guest-paid');
        $order = Order::firstOrFail();
        $this->notify($order, 'approved', '900001');
        $this->notify($order, 'approved', '900001');
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame(6, $product->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('transactional_notifications', ['order_id' => $order->id, 'type' => 'payment_confirmed']);
        $paymentMail = TransactionalNotification::where('order_id', $order->id)->where('type', 'payment_confirmed')->firstOrFail();
        $this->assertStringContainsString('/pedido/consulta/', $paymentMail->payload['order_url']);
        $this->assertNotSame(session('_guest_order_access_token'), basename(parse_url($paymentMail->payload['order_url'], PHP_URL_PATH)));
        $this->notify($order, 'refunded', '900001');
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertSame(6, $product->fresh()->stock);
        $refundMail = TransactionalNotification::where('order_id', $order->id)->where('type', 'refunded')->firstOrFail();
        $this->assertStringContainsString('/pedido/consulta/', $refundMail->payload['order_url']);
    }

    public function test_rejected_guest_payment_does_not_deduct_stock_and_housekeeping_labels_guest(): void
    {
        $product = $this->addProduct(1);
        $attempt = $this->attempt();
        $this->mock(MercadoPagoService::class)->shouldReceive('createPreference')->once()
            ->andReturn(['id' => 'guest-rejected-pref', 'url' => 'https://www.mercadopago.cl/guest-rejected']);
        $this->post('/checkout', $this->details(['attempt' => $attempt]))->assertRedirect('https://www.mercadopago.cl/guest-rejected');
        $order = Order::firstOrFail();
        $this->notify($order, 'rejected', '900002');
        $this->assertSame('rejected', $order->fresh()->payment_status);
        $this->assertSame(8, $product->fresh()->stock);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/housekeeping/orders')->assertOk()
            ->assertSee($order->number)->assertSee('Compra como invitado')->assertSee($order->customer_email);
    }

    public function test_late_approved_guest_payment_keeps_stock_incident_and_dispatch_blocked(): void
    {
        $product = $this->addProduct(1);
        $attempt = $this->attempt();
        $this->mock(MercadoPagoService::class)->shouldReceive('createPreference')->once()
            ->andReturn(['id' => 'guest-late-pref', 'url' => 'https://www.mercadopago.cl/guest-late']);
        $this->post('/checkout', $this->details(['attempt' => $attempt]))->assertRedirect('https://www.mercadopago.cl/guest-late');
        $order = Order::firstOrFail();
        $this->travel(16)->minutes();
        $this->artisan('stock:expire-reservations')->assertSuccessful();
        $this->notify($order, 'approved', '900003');
        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('pending', $order->status);
        $this->assertNotNull($order->fulfillment_issue);
        $this->assertNull($order->stock_deducted_at);
        $this->assertSame(8, $product->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseHas('stock_reservations', ['order_id' => $order->id, 'status' => 'expired']);
    }

    public function test_expired_guest_tracking_link_is_rejected_and_guest_cannot_open_account_history(): void
    {
        $order = $this->createGuestOrder();
        $token = session('_guest_order_access_token');
        GuestOrderAccessToken::where('order_id', $order->id)->update(['expires_at' => now()->subSecond()]);
        $this->get(route('guest-orders.show', $token))->assertNotFound();
        $this->get('/mi-cuenta/pedidos')->assertRedirect('/login');
        $this->get('/mi-cuenta/pedidos/'.$order->id)->assertRedirect('/login');
    }
}
