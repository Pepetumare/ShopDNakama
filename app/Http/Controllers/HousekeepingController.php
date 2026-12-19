<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class HousekeepingController extends Controller
{
    public const MODULES = [
        'productos' => 'Productos', 'categorias' => 'Categorías', 'pedidos' => 'Pedidos',
        'personalizados' => 'Personalizados', 'clientes' => 'Clientes', 'stock' => 'Stock', 'ofertas' => 'Ofertas',
        'configuracion' => 'Configuración', 'cupones' => 'Cupones', 'gift-cards' => 'Gift Cards',
    ];

    public function index(): View
    {
        return view('housekeeping.dashboard', [
            'modules' => self::MODULES,
            'stats' => [
                'Productos' => Product::count(), 'Categorías' => Category::count(),
                'Usuarios registrados' => User::count(),
                'Productos con stock bajo' => Product::query()->withAvailability()->where('products.is_active', true)
                    ->whereRaw(Product::availableStockExpression().' > 0 AND '.Product::availableStockExpression().' <= products.minimum_stock')
                    ->count('products.id'),
            ],
        ]);
    }

    public static function moduleUrl(string $module): string
    {
        return match ($module) {
            'stock' => route('housekeeping.stock.index'),
            'personalizados' => route('housekeeping.custom-requests.index'),
            'productos' => route('housekeeping.products.index'),
            'categorias' => route('housekeeping.categories.index'),
            'pedidos' => route('housekeeping.orders.index'),
            'clientes' => route('housekeeping.customers.index'),
            'cupones' => route('housekeeping.coupons.index'),
            'gift-cards' => route('housekeeping.gift-cards.index'),
            'configuracion' => route('housekeeping.settings.contact.edit'),
            default => route('housekeeping.module', $module),
        };
    }

    public function module(string $module): View|RedirectResponse
    {
        abort_unless(isset(self::MODULES[$module]), 404);

        if (in_array($module, ['productos', 'categorias', 'pedidos', 'clientes', 'cupones', 'configuracion', 'gift-cards'])) {
            return redirect(self::moduleUrl($module));
        }

        return view('housekeeping.module', ['modules' => self::MODULES, 'module' => $module, 'title' => self::MODULES[$module]]);
    }
}
