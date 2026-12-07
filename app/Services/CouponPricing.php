<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Validation\ValidationException;

class CouponPricing
{
    /** Prices are represented as integer CLP pesos when a coupon is involved. */
    public function subtotalCents(iterable $lines): int
    {
        $subtotal = 0;
        foreach ($lines as $line) {
            $subtotal += (int) round((float) $line['subtotal'] * 100);
        }

        return $subtotal;
    }

    public function quantity(iterable $lines): int
    {
        $quantity = 0;
        foreach ($lines as $line) {
            $quantity += (int) $line['quantity'];
        }

        return $quantity;
    }

    public function discountCents(int $subtotalCents, int $percent, int $quantity): int
    {
        if ($subtotalCents <= 0 || $subtotalCents % 100 !== 0 || $quantity < 1 || $percent < 1 || $percent > 99) {
            throw ValidationException::withMessages(['coupon' => 'Este descuento no puede aplicarse a un total de pago válido.']);
        }

        $subtotalPesos = intdiv($subtotalCents, 100);
        $discountPesos = intdiv(($subtotalPesos * $percent) + 50, 100);
        if ($discountPesos < 1 || $discountPesos >= $subtotalPesos || $discountPesos > $subtotalPesos - $quantity) {
            throw ValidationException::withMessages(['coupon' => 'Este descuento no permite precios válidos para todos los productos.']);
        }

        return $discountPesos * 100;
    }

    /**
     * Split each product line into at most two valid integer-peso Mercado Pago items.
     * Original order items remain untouched as the order's audit snapshot.
     */
    public function preferenceItems(Order $order): array
    {
        $order->loadMissing('items');
        $lines = $order->items->values();
        $percent = (int) $order->coupon_percent;
        $subtotal = 0;
        $quantity = 0;
        $records = [];
        foreach ($lines as $line) {
            $unitCents = (int) round((float) $line->unit_price * 100);
            if ($unitCents <= 0 || $unitCents % 100 !== 0 || (int) $line->quantity < 1) {
                throw new \RuntimeException('Coupon orders require positive whole-CLP item prices.');
            }
            $unitPesos = intdiv($unitCents, 100);
            $lineQuantity = (int) $line->quantity;
            $lineTotal = $unitPesos * $lineQuantity;
            $subtotal += $lineTotal;
            $quantity += $lineQuantity;
            $records[] = ['line' => $line, 'quantity' => $lineQuantity, 'total' => $lineTotal,
                'capacity' => $lineTotal - $lineQuantity, 'discount' => intdiv($lineTotal * $percent, 100),
                'remainder' => ($lineTotal * $percent) % 100];
        }

        $discountCents = (int) round((float) $order->discount_total * 100);
        $discountPesos = intdiv($discountCents, 100);
        if ($subtotal <= 0 || $discountCents % 100 !== 0 || $discountPesos !== intdiv(($subtotal * $percent) + 50, 100)
            || $discountPesos >= $subtotal || $discountPesos > $subtotal - $quantity) {
            throw new \RuntimeException('Coupon order snapshot cannot be represented by valid Mercado Pago items.');
        }

        $allocated = array_sum(array_column($records, 'discount'));
        $extra = $discountPesos - $allocated;
        $ranked = collect(array_keys($records))->sort(function ($a, $b) use ($records) {
            return ($records[$b]['remainder'] <=> $records[$a]['remainder'])
                ?: ($records[$a]['line']->id <=> $records[$b]['line']->id);
        })->values()->all();
        foreach ($ranked as $index) {
            if ($extra <= 0) {
                break;
            }
            $records[$index]['discount']++;
            $extra--;
        }

        foreach ($records as &$record) {
            $overflow = max(0, $record['discount'] - $record['capacity']);
            $record['discount'] -= $overflow;
            $extra += $overflow;
        }
        unset($record);
        foreach (array_keys($records) as $index) {
            if ($extra <= 0) {
                break;
            }
            $available = $records[$index]['capacity'] - $records[$index]['discount'];
            $transfer = min($available, $extra);
            $records[$index]['discount'] += $transfer;
            $extra -= $transfer;
        }
        if ($extra !== 0) {
            throw new \RuntimeException('The coupon discount cannot be allocated to positive CLP item prices.');
        }

        $items = [];
        foreach ($records as $record) {
            $line = $record['line'];
            $net = $record['total'] - $record['discount'];
            $lowPrice = intdiv($net, $record['quantity']);
            $highUnits = $net % $record['quantity'];
            $lowUnits = $record['quantity'] - $highUnits;
            $base = ['id' => (string) $line->product_id, 'title' => $line->product_name, 'currency_id' => 'CLP'];
            if ($highUnits > 0) {
                $items[] = $base + ['quantity' => $highUnits, 'unit_price' => $lowPrice + 1];
            }
            if ($lowUnits > 0) {
                $items[] = $base + ['quantity' => $lowUnits, 'unit_price' => $lowPrice];
            }
        }

        $sum = array_sum(array_map(fn ($item) => $item['quantity'] * $item['unit_price'], $items));
        if ($sum !== intdiv((int) round((float) $order->total * 100), 100)) {
            throw new \RuntimeException('Coupon preference items do not equal the stored order total.');
        }

        return $items;
    }
}
