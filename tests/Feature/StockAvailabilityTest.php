<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCollection;
use App\Models\User;
use App\Services\StockReservations;
use Illuminate\Support\Facades\DB;
use Tests\StoreTestCase;

class StockAvailabilityTest extends StoreTestCase
{
    private function hold(Product $product, int $quantity, string $status = 'active'): Order
    {
        $order = Order::create(['payment_method' => 'mercadopago', 'subtotal' => 100, 'total' => 100]);
        app(StockReservations::class)->reserve($order, [['product_id' => $product->id, 'quantity' => $quantity]]);
        if ($status !== 'active') {
            DB::table('stock_reservations')->where('order_id', $order->id)->update(['status' => $status]);
        }

        return $order;
    }

    public function test_available_stock_subtracts_only_active_and_expired_protected_reservations(): void
    {
        $product = $this->product(['stock' => 10]);
        $this->hold($product, 1, 'active');
        $this->hold($product, 2, 'expired');
        $this->hold($product, 3, 'released');
        $this->hold($product, 4, 'consumed');

        $this->assertSame(3, app(StockReservations::class)->held($product));
        $this->assertSame(7, app(StockReservations::class)->available($product));
        $listed = Product::withAvailability()->findOrFail($product->id);
        $this->assertSame(3, $listed->reserved_stock);
        $this->assertSame(7, $listed->available_stock);
        $this->assertSame('En stock', $listed->availability_label);
    }

    public function test_public_catalog_product_page_and_collection_use_real_availability(): void
    {
        $soldOut = $this->product(['name' => 'Completamente reservado', 'stock' => 4]);
        $this->hold($soldOut, 4);
        $lastFive = $this->product(['name' => 'Cinco libres', 'stock' => 7]);
        $this->hold($lastFive, 2, 'expired');

        $this->get('/catalogo?disponibilidad=stock')->assertOk()->assertSee('Cinco libres')->assertDontSee('Completamente reservado')
            ->assertSee('Últimas unidades');
        $this->get('/catalogo?disponibilidad=agotado')->assertOk()->assertSee('Completamente reservado')->assertDontSee('Cinco libres');
        $this->get(route('producto.show', $soldOut))->assertOk()->assertSee('Agotado')
            ->assertSee('0 unidades disponibles para compra')->assertSee('disabled', false);
        $this->get(route('producto.show', $lastFive))->assertOk()->assertSee('5 unidades disponibles para compra')
            ->assertSee('Completamente reservado')->assertSee('Agotado');

        $series = ProductCollection::create(['name' => 'Serie reservada', 'category_id' => $soldOut->category_id, 'is_published' => true]);
        $series->volumes()->create(['product_id' => $soldOut->id, 'volume_number' => 1]);
        $freeVolume = $this->product(['name' => 'Tomo libre', 'stock' => 1]);
        $series->volumes()->create(['product_id' => $freeVolume->id, 'volume_number' => 2]);
        $response = $this->get(route('collections.show', $series))->assertOk()->assertSee('Tomo 1, agotado')
            ->assertSee('1 unidades disponibles');
        $this->assertStringContainsString('aria-pressed="true"', $response->getContent());
    }

    public function test_catalog_reservation_projection_is_one_query_not_one_per_product(): void
    {
        foreach (range(1, 12) as $index) {
            $this->product(['name' => 'Rendimiento '.$index, 'stock' => 5]);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/catalogo')->assertOk();
        $reservationQueries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains(strtolower($query['query']), 'stock_reservations'));
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(3, $reservationQueries->count(), 'Reservation totals are queried per fixed listing statement, not per product.');
    }

    public function test_housekeeping_shows_physical_reserved_available_and_order_reservation_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->product(['name' => 'Reserva para revisión', 'stock' => 5]);
        $order = Order::create(['payment_method' => 'mercadopago', 'subtotal' => 100, 'total' => 100]);
        $order->items()->create(['product_id' => $product->id, 'product_name' => $product->name,
            'quantity' => 2, 'unit_price' => 50, 'line_total' => 100]);
        app(StockReservations::class)->reserve($order, [['product_id' => $product->id, 'quantity' => 2]]);
        DB::table('stock_reservations')->where('order_id', $order->id)->update([
            'expires_at' => now()->subMinute(), 'status' => 'active',
        ]);

        $this->actingAs($admin)->get(route('housekeeping.stock.index'))->assertOk()
            ->assertSee('Unidades físicas')->assertSee('Unidades reservadas')->assertSee('Disponibles para compra')
            ->assertViewHas('units', 3)->assertViewHas('reservedUnits', 2);
        $this->get(route('housekeeping.stock.show', $product))->assertOk()
            ->assertSee('Stock físico')->assertSee('Reservado')->assertSee('Disponible para compra');
        $this->get(route('housekeeping.orders.show', $order))->assertOk()
            ->assertSee('Vencida pero retenida')->assertSee('Sin prueba de fallo anterior al envío');
    }
}
