<?php

use App\Models\DetailPenjualan;
use App\Models\Pengguna;
use App\Models\Penjualan;
use App\Models\Produk;
use App\Services\SalesService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (config('database.connections.mysql.database') !== env('CONCURRENCY_TEST_DATABASE', 'power_gym_simplified_test')) {
    fwrite(STDERR, "Refusing to run outside power_gym_test.\n");
    exit(2);
}

$userId = Pengguna::where('username', 'kasir1')->value('id_pengguna');
$product = Produk::where('kode_produk', 'PRD-001')->firstOrFail();
$service = app(SalesService::class);
$createdIds = [];
$files = [];
$originalStock = (int) $product->stok;
$counterRow = DB::table('counter_kode')->where(['jenis_kode' => 'SLS', 'tanggal_kode' => now('Asia/Jakarta')->toDateString()])->first();
$originalCounter = $counterRow?->nilai_terakhir;
$originalReceipts = DB::table('detail_penerimaan_pembelian')->join('detail_pembelian_stok', 'detail_pembelian_stok.id_detail_pembelian_stok', '=', 'detail_penerimaan_pembelian.id_detail_pembelian_stok')->where('detail_pembelian_stok.id_produk', $product->id_produk)->pluck('qty_tersisa', 'id_detail_penerimaan')->all();

try {
    $counterBefore = (int) (DB::table('counter_kode')->where(['jenis_kode' => 'SLS', 'tanggal_kode' => now('Asia/Jakarta')->toDateString()])->value('nilai_terakhir') ?? 0);
    DB::table('produk')->where('id_produk', $product->id_produk)->update(['stok' => max($originalStock, 4)]);
    $counterSales = runCreateWorkers($userId, $product->id_produk, 4, $files);
    foreach ($counterSales as $sale) {
        if (($sale['id'] ?? null) !== null) {
            $createdIds[] = $sale['id'];
        }
        if (! ($sale['ok'] ?? false)) {
            throw new RuntimeException('Counter worker failed: '.json_encode($sale));
        }
    }
    $codes = Penjualan::whereIn('id_penjualan', $createdIds)->pluck('kode_penjualan')->all();
    if (count($codes) !== count(array_unique($codes))) {
        throw new RuntimeException('SLS codes are not unique.');
    }
    $counterAfter = (int) DB::table('counter_kode')->where(['jenis_kode' => 'SLS', 'tanggal_kode' => now('Asia/Jakarta')->toDateString()])->value('nilai_terakhir');
    if ($counterAfter - $counterBefore !== 4) {
        throw new RuntimeException('SLS counter did not advance by four.');
    }
    echo "A counter: PASS\n";

    $stock = (int) $product->fresh()->stok;
    if ($stock < 2) {
        throw new RuntimeException('Fixture product does not have enough stock for concurrency scenario.');
    }
    $firstQuantity = intdiv($stock, 2) + 1;
    $secondQuantity = intdiv($stock, 2) + 1;
    $first = $service->create($userId, ['metode_pembayaran' => 'tunai', 'details' => [['id_produk' => $product->id_produk, 'jumlah' => $firstQuantity]]]);
    $second = $service->create($userId, ['metode_pembayaran' => 'tunai', 'details' => [['id_produk' => $product->id_produk, 'jumlah' => $secondQuantity]]]);
    $createdIds[] = $first->id_penjualan;
    $createdIds[] = $second->id_penjualan;
    $results = runWorkers($first->id_penjualan, $second->id_penjualan, $files);
    if (count(array_filter($results, fn ($result) => $result['ok'])) !== 1) {
        throw new RuntimeException('Expected exactly one stock confirmation to succeed.');
    }
    if ($product->fresh()->stok < 0) {
        throw new RuntimeException('Product stock became negative.');
    }
    $failedId = $results[0]['ok'] ? $second->id_penjualan : $first->id_penjualan;
    if (Penjualan::findOrFail($failedId)->status_pembayaran !== 'pending') {
        throw new RuntimeException('Failed sale did not remain pending.');
    }
    if (DetailPenjualan::where('id_penjualan', $failedId)->whereNotNull('hpp_satuan')->exists()) {
        throw new RuntimeException('Failed sale stored partial HPP.');
    }
    echo "B stock confirmation: PASS\n";

    $same = $service->create($userId, ['metode_pembayaran' => 'tunai', 'details' => [['id_produk' => $product->id_produk, 'jumlah' => 1]]]);
    $createdIds[] = $same->id_penjualan;
    $results = runWorkers($same->id_penjualan, $same->id_penjualan, $files);
    if (count(array_filter($results, fn ($result) => $result['ok'])) !== 1) {
        throw new RuntimeException('Expected exactly one same-sale confirmation to succeed.');
    }
    if (Penjualan::findOrFail($same->id_penjualan)->status_pembayaran !== 'berhasil') {
        throw new RuntimeException('Same sale did not finish successfully.');
    }
    echo "C same-sale confirmation: PASS\n";
} finally {
    foreach ($files as $file) {
        @unlink($file);
    }
    if ($createdIds) {
        DetailPenjualan::whereIn('id_penjualan', $createdIds)->delete();
        Penjualan::whereIn('id_penjualan', $createdIds)->delete();
    }
    foreach ($originalReceipts as $id => $quantity) {
        DB::table('detail_penerimaan_pembelian')->where('id_detail_penerimaan', $id)->update(['qty_tersisa' => $quantity]);
    }
    DB::table('produk')->where('id_produk', $product->id_produk)->update(['stok' => $originalStock]);
    if ($counterRow) {
        DB::table('counter_kode')->where('id_counter_kode', $counterRow->id_counter_kode)->update(['nilai_terakhir' => $originalCounter]);
    } else {
        DB::table('counter_kode')->where(['jenis_kode' => 'SLS', 'tanggal_kode' => now('Asia/Jakarta')->toDateString()])->delete();
    }
}

function runCreateWorkers(int $userId, int $productId, int $count, array &$files): array
{
    $base = sys_get_temp_dir().'/powergym-sales-create-'.bin2hex(random_bytes(6));
    $go = $base.'.go';
    $commands = [];
    $readies = [];
    $results = [];
    $worker = __DIR__.'/sales_worker.php';
    for ($i = 0; $i < $count; $i++) {
        $ready = $base.'-'.$i.'.ready';
        $result = $base.'-'.$i.'.json';
        $readies[] = $ready;
        $results[] = $result;
        $files = array_merge($files, [$ready, $result]);
        $commands[] = PHP_BINARY.' '.escapeshellarg($worker).' create 0 '.$userId.' '.$productId.' 1 '.escapeshellarg($ready).' '.escapeshellarg($go).' '.escapeshellarg($result);
    }
    $processes = [];
    foreach ($commands as $command) {
        $processes[] = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    }
    $deadline = microtime(true) + 30;
    while (count(array_filter($readies, 'is_file')) !== $count && microtime(true) < $deadline) {
        usleep(10000);
    }
    if (count(array_filter($readies, 'is_file')) !== $count) {
        throw new RuntimeException('Create worker readiness timeout.');
    }
    file_put_contents($go, 'go');
    $files[] = $go;
    foreach ($processes as $process) {
        proc_close($process);
    }

    return array_map(fn ($file) => json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR), $results);
}

function runWorkers(int $firstSale, int $secondSale, array &$files): array
{
    $base = sys_get_temp_dir().'/powergym-sales-'.bin2hex(random_bytes(6));
    $readyOne = $base.'-1.ready';
    $readyTwo = $base.'-2.ready';
    $go = $base.'.go';
    $resultOne = $base.'-1.json';
    $resultTwo = $base.'-2.json';
    $files = array_merge($files, [$readyOne, $readyTwo, $go, $resultOne, $resultTwo]);
    $worker = __DIR__.'/sales_worker.php';
    $commands = [
        PHP_BINARY.' '.escapeshellarg($worker).' confirm '.$firstSale.' 0 0 0 '.escapeshellarg($readyOne).' '.escapeshellarg($go).' '.escapeshellarg($resultOne),
        PHP_BINARY.' '.escapeshellarg($worker).' confirm '.$secondSale.' 0 0 0 '.escapeshellarg($readyTwo).' '.escapeshellarg($go).' '.escapeshellarg($resultTwo),
    ];
    $processes = [];
    foreach ($commands as $command) {
        $processes[] = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    }
    $deadline = microtime(true) + 30;
    while ((! is_file($readyOne) || ! is_file($readyTwo)) && microtime(true) < $deadline) {
        usleep(10000);
    }
    if (! is_file($readyOne) || ! is_file($readyTwo)) {
        throw new RuntimeException('Worker readiness timeout.');
    }
    file_put_contents($go, 'go');
    foreach ($processes as $process) {
        proc_close($process);
    }

    return [json_decode(file_get_contents($resultOne), true, 512, JSON_THROW_ON_ERROR), json_decode(file_get_contents($resultTwo), true, 512, JSON_THROW_ON_ERROR)];
}
