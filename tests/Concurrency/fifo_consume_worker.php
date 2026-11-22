<?php

use App\Services\InventoryPurchasingService;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.mysql.database') !== 'power_gym_test') exit(2);
$run = $argv[1] ?? ''; $productId = (int)($argv[2] ?? 0); $quantity = (int)($argv[3] ?? 0); $ready = $argv[4] ?? ''; $go = $argv[5] ?? ''; $result = $argv[6] ?? '';
file_put_contents($ready, 'ready');
$deadline = microtime(true) + 30;
while (!is_file($go) && microtime(true) < $deadline) usleep(10000);
try {
    if (!is_file($go)) throw new RuntimeException('Concurrency barrier timeout.');
    $value = app(InventoryPurchasingService::class)->consume($productId, $quantity);
    file_put_contents($result, json_encode(['ok' => true, 'value' => $value], JSON_THROW_ON_ERROR));
    exit(0);
} catch (Throwable $exception) {
    file_put_contents($result, json_encode(['ok' => false, 'class' => $exception::class, 'message' => $exception->getMessage()], JSON_THROW_ON_ERROR));
    exit(1);
}
