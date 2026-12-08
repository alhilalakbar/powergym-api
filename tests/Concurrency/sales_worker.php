<?php

use App\Models\Penjualan;
use App\Services\SalesService;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (config('database.connections.mysql.database') !== env('CONCURRENCY_TEST_DATABASE', 'power_gym_simplified_test')) {
    exit(2);
}

$operation = $argv[1] ?? '';
$saleId = (int) ($argv[2] ?? 0);
$userId = (int) ($argv[3] ?? 0);
$productId = (int) ($argv[4] ?? 0);
$quantity = (int) ($argv[5] ?? 0);
$ready = $argv[6] ?? '';
$go = $argv[7] ?? '';
$result = $argv[8] ?? '';

file_put_contents($ready, 'ready');
$deadline = microtime(true) + 30;
while (! is_file($go) && microtime(true) < $deadline) {
    usleep(10000);
}

try {
    if (! is_file($go)) {
        throw new RuntimeException('Concurrency barrier timeout.');
    }
    $service = app(SalesService::class);
    $value = match ($operation) {
        'confirm' => $service->confirm(Penjualan::findOrFail($saleId)),
        'create' => $service->create($userId, ['metode_pembayaran' => 'tunai', 'details' => [['id_produk' => $productId, 'jumlah' => $quantity]]]),
        default => throw new InvalidArgumentException('Unsupported operation.'),
    };
    file_put_contents($result, json_encode(['ok' => true, 'id' => $value->id_penjualan, 'status' => $value->status_pembayaran], JSON_THROW_ON_ERROR));
    exit(0);
} catch (Throwable $exception) {
    file_put_contents($result, json_encode(['ok' => false, 'class' => $exception::class, 'message' => $exception->getMessage()], JSON_THROW_ON_ERROR));
    exit(1);
}
