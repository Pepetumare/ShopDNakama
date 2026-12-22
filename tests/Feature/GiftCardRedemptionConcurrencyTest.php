<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Models\GiftCardBatch;
use App\Models\GiftCardTemplate;
use App\Models\User;
use App\Services\GiftCardLedgerService;
use App\Services\GiftCardOperationsService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class GiftCardRedemptionConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('GIFT_CARD_INNODB_TEST') !== '1') {
            $this->markTestSkipped('Requires the explicitly enabled disposable MySQL 8.4 test instance.');
        }

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => 33317,
            'database.connections.mysql.database' => 'nakama_com01_test',
            'database.connections.mysql.username' => (string) getenv('GIFT_CARD_DB_USERNAME'),
            'database.connections.mysql.password' => (string) getenv('GIFT_CARD_DB_PASSWORD'),
            'database.connections.mysql.url' => null,
        ]);
        DB::purge('mysql');

        $server = DB::selectOne('SELECT @@port AS port, @@version AS version, @@version_comment AS version_comment, @@datadir AS datadir');
        $this->assertSame(33317, (int) $server->port);
        $this->assertStringStartsWith('8.4.', $server->version);
        $this->assertStringContainsString('MySQL Community Server', $server->version_comment);
        $this->assertSame($this->normalizedPath((string) getenv('GIFT_CARD_TEST_DATADIR')), $this->normalizedPath($server->datadir));
        $this->assertSame('nakama_com01_test', DB::connection('mysql')->getDatabaseName());

        Artisan::call('migrate:fresh', ['--database' => 'mysql', '--force' => true]);
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('g', 32)),
            'gift_cards.physical_redemption_enabled' => true,
        ]);
    }

    public function test_two_simultaneous_redemptions_can_reserve_a_physical_card_only_once(): void
    {
        $template = GiftCardTemplate::where('face_value', 10000)->where('modality', 'physical_single_use')->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);
        $batch = GiftCardBatch::create([
            'uuid' => (string) Str::uuid(),
            'template_id' => $template->id,
            'modality' => $template->modality,
            'quantity' => 1,
            'unit_face_value' => 10000,
            'nominal_total' => 10000,
            'request_key' => (string) Str::uuid(),
            'batch_reference' => 'GC-RACE-'.strtoupper(Str::random(10)),
            'created_by' => $admin->id,
        ]);
        $card = GiftCard::forceCreate([
            'uuid' => (string) Str::uuid(),
            'batch_id' => $batch->id,
            'template_id' => $template->id,
            'modality' => $template->modality,
            'face_value' => 10000,
            'currency' => 'CLP',
            'code_ciphertext' => 'test-ciphertext',
            'code_digest' => hash('sha256', (string) Str::uuid()),
            'code_last_four' => '1234',
            'status' => 'generated',
        ]);
        app(GiftCardOperationsService::class)->activate($card, [
            'verified_in_atom' => true,
            'payment_method' => 'cash',
            'atom_reference' => 'ATOM-RACE-ACTIVATION',
            'idempotency_key' => (string) Str::uuid(),
            'observation' => null,
        ], $admin->id);

        $directory = sys_get_temp_dir().'/nakama-gift-card-race-'.Str::uuid();
        mkdir($directory);
        $gate = $directory.'/go';
        $workers = [];

        try {
            foreach ([1, 2] as $number) {
                $workers[] = new Process([
                    PHP_BINARY,
                    base_path('tests/Support/gift-card-redemption-worker.php'),
                    (string) $card->uuid,
                    (string) (10000 + $number),
                    (string) Str::uuid(),
                    (string) $admin->id,
                    $directory.'/ready-'.$number,
                    $gate,
                ], base_path(), [
                    'APP_ENV' => 'testing',
                    'DB_CONNECTION' => 'mysql',
                    'DB_HOST' => '127.0.0.1',
                    'DB_PORT' => '33317',
                    'DB_DATABASE' => 'nakama_com01_test',
                    'DB_USERNAME' => (string) getenv('GIFT_CARD_DB_USERNAME'),
                    'DB_PASSWORD' => (string) getenv('GIFT_CARD_DB_PASSWORD'),
                    'DB_URL' => '',
                    'GIFT_CARD_TEST_DATADIR' => (string) getenv('GIFT_CARD_TEST_DATADIR'),
                ], timeout: 30);
                $workers[array_key_last($workers)]->start();
            }

            $deadline = microtime(true) + 15;
            while (! file_exists($directory.'/ready-1') || ! file_exists($directory.'/ready-2')) {
                if (microtime(true) > $deadline) {
                    $this->fail('Gift Card workers did not reach the concurrency barrier.');
                }
                usleep(10000);
            }

            file_put_contents($gate, 'go');
            $results = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $results[] = trim($worker->getOutput());
            }
            sort($results);

            $this->assertSame(['rejected:409', 'reserved'], $results);
            $this->assertDatabaseCount('gift_card_redemptions', 1);
            $this->assertSame(0, app(GiftCardLedgerService::class)->summary($card->fresh())['available']);
            $this->assertDatabaseCount('gift_card_movements', 2);
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            foreach (glob($directory.'/*') ?: [] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            rmdir($directory);
        }
    }

    private function normalizedPath(string $path): string
    {
        return strtolower(rtrim(str_replace('\\', '/', $path), '/')).'/';
    }
}
