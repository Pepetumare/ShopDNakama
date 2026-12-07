<?php

namespace App\Http\Controllers\Housekeeping;

use App\Http\Controllers\Controller;
use App\Http\Requests\Housekeeping\OrderFilterRequest;
use App\Http\Requests\Housekeeping\UpdateOrderStatusRequest;
use App\Models\CheckoutAttempt;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\StockReservations;
use App\Services\TransactionalNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(OrderFilterRequest $request): View
    {
        $filters = $request->validated();
        $query = Order::with('user');
        if (filled($filters['q'] ?? null)) {
            $search = '%'.$filters['q'].'%';
            $query->where(fn ($query) => $query->where('number', 'like', $search)->orWhere('customer_name', 'like', $search)
                ->orWhere('customer_email', 'like', $search)->orWhereHas('user', fn ($user) => $user->where('name', 'like', $search)->orWhere('email', 'like', $search)));
        }
        foreach (['status', 'payment_status'] as $field) {
            if ($filters[$field] ?? null) {
                $query->where($field, $filters[$field]);
            }
        }
        if ($filters['customer_id'] ?? null) {
            $query->where('user_id', $filters['customer_id']);
        }
        if ($filters['date_from'] ?? null) {
            $query->where('created_at', '>=', $filters['date_from'].' 00:00:00');
        }
        if ($filters['date_to'] ?? null) {
            $query->where('created_at', '<', Carbon::parse($filters['date_to'])->addDay()->startOfDay());
        }

        return view('housekeeping.orders.index', [
            'orders' => $query->latest()->orderByDesc('id')->paginate(15)->withQueryString(),
            'customers' => User::whereHas('orders')->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function show(Order $order, StockReservations $stockReservations): View
    {
        Gate::authorize('manage', $order);
        $reservations = $stockReservations->rows($order);
        $attempt = CheckoutAttempt::where('order_id', $order->id)->first();
        $holdReason = $stockReservations->holdReason($order, $attempt);
        $productNames = Product::whereKey($reservations->keys())->pluck('name', 'id');
        $reservations->transform(function ($row) use ($holdReason, $productNames) {
            $isHeld = in_array($row->status, ['active', 'expired'], true);
            $expired = $row->status === 'expired'
                || ($row->status === 'active' && $row->expires_at && now()->gte(Carbon::parse($row->expires_at)));
            $row->product_name = $productNames->get($row->product_id, 'Producto '.$row->product_id);
            $row->display_status = match (true) {
                $isHeld && $expired => 'Vencida pero retenida',
                $row->status === 'active' => 'Activa',
                $row->status === 'released' => 'Liberada',
                $row->status === 'consumed' => 'Consumida',
                default => $row->status,
            };
            $row->display_reason = $isHeld
                ? ($holdReason ?? 'No consta una liberación; la reserva continúa retenida.')
                : ($row->release_reason ?: null);

            return $row;
        });

        return view('housekeeping.orders.show', [
            'order' => $order->load(['user', 'items', 'customRequest']),
            'reservations' => $reservations,
        ]);
    }

    public function updateStatus(UpdateOrderStatusRequest $request, Order $order): RedirectResponse
    {
        Gate::authorize('manage', $order);
        DB::transaction(function () use ($request, $order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $status = $request->validated('status');
            $rank = ['pending' => 0, 'pendiente' => 0, 'confirmed' => 1, 'confirmado' => 1,
                'preparando' => 2, 'enviado' => 3, 'entregado' => 4, 'cancelado' => 5];
            if ($rank[$status] < ($rank[$locked->status] ?? 5)
                || ($status === 'cancelado' && in_array($locked->status, ['enviado', 'entregado'], true))) {
                throw ValidationException::withMessages(['status' => 'El estado actual no permite esa transición.']);
            }
            if (in_array($status, ['confirmed', 'confirmado', 'preparando', 'enviado', 'entregado'], true)) {
                $locked->assertFulfillable();
            }
            if ($locked->status === $status) {
                return false;
            }
            $locked->update(['status' => $status]);

            $kind = match ($status) {
                'preparando' => 'preparing', 'enviado' => 'shipped', 'entregado' => 'delivered',
                'cancelado' => in_array($locked->payment_status, ['refunded', 'reembolsado'], true) ? 'refunded' : 'cancelled', default => null,
            };
            if ($kind && filled($locked->customer_email)) {
                app(TransactionalNotifications::class)->queue($kind, $locked->customer_email, [], $locked, $kind.':'.$locked->id);
            }

            return true;
        }, 3);

        return to_route('housekeeping.orders.show', $order)->with('status', 'Estado del pedido actualizado correctamente.');
    }
}
