<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShoppingCart
{
    public function __construct(private StockReservations $reservations) {}

    private function cart(Request $request): Cart
    {
        return $request->user()->cart()->firstOrCreate();
    }

    private function quantities(Request $request): array
    {
        return $request->user()
            ? $this->cart($request)->items()->pluck('quantity', 'product_id')->all()
            : $request->session()->get('cart', []);
    }

    /** Read checkout quantities without pruning the customer's cart on validation failure. */
    public function checkoutQuantities(Request $request): array
    {
        if ($request->user()) {
            return $request->user()->cart()->first()?->items()->orderBy('product_id')->pluck('quantity', 'product_id')->all() ?? [];
        }

        return $request->session()->get('cart', []);
    }

    /** Clear only if the cart still exactly matches the successfully published order. */
    public function clearIfUnchanged(Request $request, array $purchased): bool
    {
        $current = $this->checkoutQuantities($request);
        $normalize = static function (array $items): array {
            $normalized = [];
            foreach ($items as $id => $quantity) {
                if (! is_numeric($id) || filter_var($quantity, FILTER_VALIDATE_INT) === false) {
                    return [];
                }
                $normalized[(int) $id] = (int) $quantity;
            }
            ksort($normalized);

            return $normalized;
        };
        if (! $purchased || $normalize($current) !== $normalize($purchased)) {
            return false;
        }

        if ($request->user()) {
            $request->user()->cart()->first()?->items()->delete();
        } else {
            $request->session()->forget('cart');
        }

        return true;
    }

    private function save(Request $request, int $id, int $quantity): void
    {
        if ($request->user()) {
            $items = $this->cart($request)->items();
            if ($quantity > 0) {
                $items->updateOrCreate(['product_id' => $id], ['quantity' => $quantity]);
            } else {
                $items->where('product_id', $id)->delete();
            }
        } else {
            $cart = $request->session()->get('cart', []);
            if ($quantity > 0) {
                $cart[$id] = $quantity;
            } else {
                unset($cart[$id]);
            }
            $request->session()->put('cart', $cart);
        }
    }

    public function change(Request $request, int $id, int $quantity, bool $add = false): void
    {
        DB::transaction(function () use ($request, $id, $quantity, $add) {
            // Serialize changes to the same user's cart, including repeated adds.
            if ($request->user()) {
                $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            }
            $product = Product::visible()->whereKey($id)->lockForUpdate()->firstOrFail();
            $current = (int) ($this->quantities($request)[$id] ?? 0);
            abort_if(! $add && $current === 0, 404);
            $desired = $add ? $current + $quantity : $quantity;
            $available = $this->reservations->available($product);
            if ($desired < 1 || $desired > $available) {
                throw ValidationException::withMessages(['quantity' => 'Stock insuficiente. Disponibles para compra: '.$available.' unidades.']);
            }
            $this->save($request, $id, $desired);
        });
    }

    public function remove(Request $request, int $id): void
    {
        DB::transaction(function () use ($request, $id) {
            if ($request->user()) {
                $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            }
            // The product ID is always resolved within the current owner's cart.
            abort_unless(array_key_exists($id, $this->quantities($request)), 404);
            $this->save($request, $id, 0);
        }, 3);
    }

    public function lines(Request $request): Collection
    {
        $quantities = $this->quantities($request);
        $products = Product::visible()->withAvailability()->with('images')->whereKey(array_keys($quantities))->get()->keyBy('id');
        $lines = collect();
        foreach ($quantities as $id => $quantity) {
            $product = $products->get($id);
            $requested = (int) $quantity;
            if (! $product) {
                $this->save($request, (int) $id, 0);

                continue;
            }
            if ($requested > 0) {
                // Integer cents keep totals exact; all prices come from the database.
                $cents = (int) round((float) $product->current_price * 100);
                $lines->push(['product' => $product, 'quantity' => $requested, 'available_stock' => $product->available_stock,
                    'stock_issue' => $requested > $product->available_stock, 'price' => $cents / 100,
                    'subtotal' => $cents * $requested / 100]);
            }
        }

        return $lines;
    }

    public function merge(Request $request): void
    {
        $guest = $request->session()->get('cart', []);
        if (! $guest) {
            return;
        }
        ksort($guest, SORT_NUMERIC);
        DB::transaction(function () use ($request, $guest) {
            $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $hasShortage = false;
            foreach ($guest as $id => $quantity) {
                $product = Product::visible()->whereKey($id)->lockForUpdate()->first();
                $current = (int) ($this->quantities($request)[$id] ?? 0);
                $desired = $current + (int) $quantity;
                $this->save($request, (int) $id, $product ? $desired : 0);
                if ($product && $desired > $this->reservations->available($product)) {
                    $hasShortage = true;
                }
            }
            if ($hasShortage) {
                $request->session()->flash('cart-warning', 'Algunos productos superan el stock disponible para compra. Conservamos tu carrito; revisa las unidades antes de continuar.');
            }
        });
        $request->session()->forget('cart');
    }
}
