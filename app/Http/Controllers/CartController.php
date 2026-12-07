<?php

namespace App\Http\Controllers;

use App\Services\CouponService;
use App\Services\ShoppingCart;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function index(Request $request, ShoppingCart $cart, CouponService $coupons)
    {
        $lines = $cart->lines($request);
        $quote = $coupons->cartQuote($request, $lines);

        return view('store.cart', ['lines' => $lines, 'total' => $lines->sum('subtotal'), 'couponQuote' => $quote,
            'payableTotal' => max(0, $lines->sum('subtotal') - $quote['discount_cents'] / 100)]);
    }

    public function coupon(Request $request, ShoppingCart $cart, CouponService $coupons)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:64']]);
        $result = $coupons->applyToCart($request, $data['code'], $cart->lines($request));

        return back()->with($result['ok'] ? 'coupon-status' : 'coupon-error', $result['message']);
    }

    public function removeCoupon(Request $request, CouponService $coupons)
    {
        $coupons->removeFromCart($request);

        return back()->with('coupon-status', 'Se quitó el cupón del carrito.');
    }

    public function store(Request $request, ShoppingCart $cart)
    {
        $data = $request->validate(['product_id' => ['required', 'integer'], 'quantity' => ['required', 'integer', 'min:1', 'max:2147483647']]);
        $cart->change($request, $data['product_id'], $data['quantity'], true);

        return back()->with('cart-status', 'Producto agregado');
    }

    public function update(Request $request, ShoppingCart $cart, int $product)
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:2147483647']]);
        $cart->change($request, $product, $data['quantity']);

        return back()->with('cart-status', 'Cantidad actualizada');
    }

    public function destroy(Request $request, ShoppingCart $cart, int $product)
    {
        $cart->remove($request, $product);

        return back()->with('cart-status', 'Producto eliminado');
    }
}
