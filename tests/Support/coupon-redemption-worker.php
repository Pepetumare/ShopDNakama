<?php

use App\Models\CheckoutAttempt;
use App\Models\Order;
use App\Services\CouponService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
file_put_contents($argv[4], 'ready');
$deadline = microtime(true) + 20;
while (! file_exists($argv[5])) {
    if (microtime(true) > $deadline) {
        exit(2);
    }
    usleep(10000);
}

try {
    DB::transaction(function () use ($argv) {
        $attempt = CheckoutAttempt::whereKey((int) $argv[2])->lockForUpdate()->firstOrFail();
        $coupon = app(CouponService::class)->prepareReservation($attempt, $argv[3], 10000, 1);
        $order = Order::create(['customer_name' => 'Concurrent buyer', 'customer_email' => 'synthetic@example.test',
            'status' => 'pending', 'payment_status' => 'pending', 'payment_method' => 'mercadopago',
            'subtotal' => 100, 'shipping_cost' => 0, 'shipping_payment_method' => Order::SHIPPING_PAYMENT_ON_DELIVERY,
            'discount_total' => 10, 'total' => 90, 'coupon_id' => $coupon->id,
            'coupon_code' => $coupon->code, 'coupon_percent' => $coupon->discount_percent]);
        app(CouponService::class)->reserveForOrder($coupon, $argv[3], $attempt, $order, 1000);
    }, 3);
    echo "reserved\n";
} catch (ValidationException $exception) {
    $message = $exception->errors()['coupon'][0] ?? '';
    echo str_contains($message, 'límite de usos') ? "capacity\n" : "identity\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage()."\n");
    exit(1);
}
