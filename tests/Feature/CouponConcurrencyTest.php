<?php

namespace Tests\Feature;

use App\Models\CheckoutAttempt;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Services\CouponIdentity;
use App\Services\CouponService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class CouponConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('NAKAMA_COUPON_RACE') !== '1') {
            $this->markTestSkipped('Requires the disposable MariaDB/InnoDB database nakama_cup001_test.');
        }
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame(33319, (int) config('database.connections.mysql.port'));
        $this->assertSame('nakama_cup001_test', DB::connection()->getDatabaseName());
        $this->assertContains(DB::connection()->getDriverTitle(), ['MySQL', 'MariaDB']);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
    }

    public function test_eleven_simultaneous_reservations_cannot_exceed_ten_coupon_uses(): void
    {
        $coupon = Coupon::create(['code' => 'RACE10', 'discount_percent' => 10, 'max_uses' => 10, 'is_active' => true]);
        $attempts = collect(range(1, 11))->map(fn ($i) => CheckoutAttempt::create([
            'token' => hash('sha256', 'coupon-race-'.$i), 'cart_hash' => str_repeat('a', 64), 'state' => 'draft',
            'coupon_id' => $coupon->id, 'coupon_code' => $coupon->code, 'coupon_percent' => 10, 'coupon_discount_cents' => 1000,
        ]));
        $results = $this->race($attempts->values()->all(), fn ($i) => app(CouponIdentity::class)->emailHash("buyer$i@example.test"));
        sort($results);
        $expected = array_merge(array_fill(0, 10, 'reserved'), ['capacity']);
        sort($expected);
        $this->assertSame($expected, $results);
        $this->assertSame(10, CouponRedemption::where('coupon_id', $coupon->id)->where('status', CouponRedemption::RESERVED)->count());
        $this->assertSame(10, app(CouponService::class)->usageCounts($coupon)['protected']);
    }

    public function test_same_verified_email_can_reserve_only_once_across_parallel_attempts(): void
    {
        $coupon = Coupon::create(['code' => 'ONCE', 'discount_percent' => 10, 'max_uses' => 5, 'is_active' => true]);
        $attempts = collect(range(1, 2))->map(fn ($i) => CheckoutAttempt::create([
            'token' => hash('sha256', 'same-email-'.$i), 'cart_hash' => str_repeat('b', 64), 'state' => 'draft',
            'coupon_id' => $coupon->id, 'coupon_code' => $coupon->code, 'coupon_percent' => 10, 'coupon_discount_cents' => 1000,
        ]));
        $identity = app(CouponIdentity::class)->emailHash('same@example.test');
        $results = $this->race($attempts->values()->all(), fn () => $identity);
        sort($results);
        $this->assertSame(['identity', 'reserved'], $results);
        $this->assertSame(1, CouponRedemption::where('coupon_id', $coupon->id)->where('identity_hash', $identity)->count());
    }

    private function race(array $attempts, callable $identityFor): array
    {
        $directory = sys_get_temp_dir().'/nakama-coupon-race-'.Str::uuid();
        mkdir($directory);
        $workers = [];
        try {
            foreach ($attempts as $index => $attempt) {
                $ready = $directory.'/ready'.$index;
                $process = new Process([PHP_BINARY, base_path('tests/Support/coupon-redemption-worker.php'),
                    (string) $attempt->coupon_id, (string) $attempt->id, $identityFor($index + 1), $ready, $directory.'/go'],
                    base_path(), timeout: 45);
                $process->start();
                $workers[] = $process;
            }
            $deadline = microtime(true) + 20;
            while (count(glob($directory.'/ready*') ?: []) < count($workers)) {
                if (microtime(true) > $deadline) {
                    $this->fail('Los procesos CUP-001 no llegaron a la barrera.');
                }
                usleep(10000);
            }
            file_put_contents($directory.'/go', 'go');
            $results = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $results[] = trim($worker->getOutput());
            }

            return $results;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            foreach (glob($directory.'/*') ?: [] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($directory);
        }
    }
}
