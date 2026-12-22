<?php

use App\Models\GiftCard;
use App\Services\GiftCardOperationsService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'database.default' => 'mysql',
    'database.connections.mysql.host' => '127.0.0.1',
    'database.connections.mysql.port' => 33317,
    'database.connections.mysql.database' => 'nakama_com01_test',
    'database.connections.mysql.username' => (string) getenv('GIFT_CARD_DB_USERNAME'),
    'database.connections.mysql.password' => (string) getenv('GIFT_CARD_DB_PASSWORD'),
    'database.connections.mysql.url' => null,
    'gift_cards.physical_redemption_enabled' => true,
]);
DB::purge('mysql');

$server = DB::selectOne('SELECT @@port AS port, @@version AS version_comment, @@datadir AS datadir');
if ((int) $server->port !== 33317
    || ! str_starts_with($server->version_comment, '8.4.')
    || strtolower(rtrim(str_replace('\\', '/', $server->datadir), '/')).'/' !== strtolower(rtrim(str_replace('\\', '/', (string) getenv('GIFT_CARD_TEST_DATADIR')), '/')).'/') {
    exit(3);
}

file_put_contents($argv[5], 'ready');
$deadline = microtime(true) + 15;
while (! file_exists($argv[6])) {
    if (microtime(true) > $deadline) {
        exit(2);
    }
    usleep(10000);
}

try {
    app(GiftCardOperationsService::class)->reservePhysical(
        GiftCard::where('uuid', $argv[1])->firstOrFail(),
        (int) $argv[2],
        $argv[3],
        (int) $argv[4],
    );
    echo 'reserved';
} catch (HttpExceptionInterface $exception) {
    echo 'rejected:'.$exception->getStatusCode();
}
