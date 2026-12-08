<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (config('database.connections.mysql.database') !== 'power_gym_test') {
    exit(2);
}
$base = getenv('MASTER_CODE_TEST_URL') ?: 'http://powergym-api.test/api/v1';
$password = getenv('MASTER_CODE_TEST_PASSWORD') ?: 'powergym-admin-dev';
$kind = $argv[1] ?? 'product';
$token = getenv('MASTER_CODE_TEST_TOKEN');
if (! $token) {
    $login = Http::post($base.'/auth/login', ['username' => 'admin1', 'password' => $password]);
    if (! $login->successful()) {
        exit(3);
    }
    $token = $login->json('data.token');
}
$body = $kind === 'supplier'
    ? ['nama_supplier' => 'Concurrent Supplier '.bin2hex(random_bytes(3)), 'status_supplier' => 'aktif']
    : ['id_kategori_produk' => DB::table('kategori_produk')->value('id_kategori_produk'), 'nama_produk' => 'Concurrent Product '.bin2hex(random_bytes(3)), 'harga' => 10, 'stok_minimum' => 1, 'stok_maksimum' => 100, 'status_produk' => 'aktif'];
$path = $kind === 'supplier' ? 'supplier' : 'produk';
$response = Http::withToken($token)->post($base.'/'.$path, $body);
echo json_encode(['status' => $response->status(), 'code' => $response->json('data.'.($kind === 'supplier' ? 'kode_supplier_produk' : 'kode_produk'))]);
