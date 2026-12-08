<?php

use App\Models\DetailPembelianStok;
use App\Models\DetailPenerimaanPembelian;
use App\Models\PembelianStok;
use App\Models\PermintaanPembelian;
use App\Models\Produk;
use App\Models\SupplierProduk;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$database = (string) config('database.connections.mysql.database');
if (! str_starts_with($database, 'power_gym_test')) {
    fwrite(STDERR, "Refusing non-test database.\n");
    exit(2);
}
$base = getenv('PURCHASING_TEST_URL') ?: 'http://127.0.0.1:8102/api/v1';
$adminUser = getenv('PURCHASING_TEST_USERNAME') ?: 'admin1';
$password = getenv('PURCHASING_TEST_PASSWORD') ?: 'powergym-admin-dev';
$admin = DB::table('pengguna')->where('username', $adminUser)->value('id_pengguna');
$owner = DB::table('pengguna')->where('username', 'owner')->value('id_pengguna');
$supplier = SupplierProduk::where('status_supplier', 'aktif')->firstOrFail();
$run = bin2hex(random_bytes(5));
$createdProducts = [];
$requestIds = [];
$purchaseIds = [];
$saleIds = [];
function req(string $url, string $token, array $body = []): array
{
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer '.$token, 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_TIMEOUT => 60]);
    $text = curl_exec($c);
    $r = ['status' => (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'json' => json_decode($text ?: '', true), 'error' => curl_error($c)];
    curl_close($c);

    return $r;
}
function parallelReq(array $items): array
{
    $m = curl_multi_init();
    $hs = [];
    foreach ($items as $k => $x) {
        $c = curl_init($x['url']);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer '.$x['token'], 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($x['body']), CURLOPT_TIMEOUT => 60]);
        curl_multi_add_handle($m, $c);
        $hs[$k] = $c;
    }do {
        $n = 0;
        curl_multi_exec($m, $n);
        if ($n) {
            curl_multi_select($m, 1);
        }
    } while ($n);
    $out = [];
    foreach ($hs as $k => $c) {
        $out[$k] = ['status' => (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'json' => json_decode(curl_multi_getcontent($c) ?: '', true)];
        curl_multi_remove_handle($m, $c);
        curl_close($c);
    }curl_multi_close($m);

    return $out;
}
function productFixture(string $run, array &$ids): Produk
{
    $p = Produk::create(['id_kategori_produk' => DB::table('kategori_produk')->value('id_kategori_produk'), 'kode_produk' => 'P3B-'.$run.'-'.count($ids), 'nama_produk' => 'P3B concurrency', 'harga' => 10, 'stok' => 0, 'stok_minimum' => 0, 'stok_maksimum' => 100, 'status_produk' => 'aktif']);
    $ids[] = $p->id_produk;

    return $p;
}
function approvedRequest(int $productId, int $qty, int $admin, int $owner, array &$ids): PermintaanPembelian
{
    $r = PermintaanPembelian::create(['id_pengaju' => $admin, 'id_penyetuju' => $owner, 'kode_permintaan' => 'P3B-'.bin2hex(random_bytes(4)), 'tanggal_permintaan' => now('Asia/Jakarta'), 'tanggal_persetujuan' => now('Asia/Jakarta'), 'status_permintaan' => 'disetujui']);
    $ids[] = $r->id_permintaan;
    DB::table('detail_permintaan_pembelian')->insert(['id_permintaan' => $r->id_permintaan, 'id_produk' => $productId, 'jumlah_diminta' => $qty, 'jumlah_disetujui' => $qty]);

    return $r->fresh('details');
}
function makePurchase(PermintaanPembelian $r, int $productId, int $supplier, int $admin, array &$ids, int $qty = 1): PembelianStok
{
    $p = DB::table('pembelian_stok')->insertGetId(['id_permintaan' => $r->id_permintaan, 'id_supplier_produk' => $supplier, 'id_pengguna' => $admin, 'kode_pembelian' => 'P3B-'.bin2hex(random_bytes(4)), 'tanggal_pembelian' => now(), 'metode_pembayaran' => 'tunai', 'status_pembayaran' => 'belum_lunas', 'total_harga' => $qty * 10, 'status_penerimaan' => 'belum_diterima', 'status_pembelian' => 'dipesan']);
    $ids[] = $p;
    DetailPembelianStok::create(['id_pembelian_stok' => $p, 'id_produk' => $productId, 'jumlah' => $qty, 'harga_beli_satuan' => 10, 'subtotal' => $qty * 10]);

    return PembelianStok::findOrFail($p)->fresh();
}
try {
    $login = req($base.'/auth/login', '', ['username' => $adminUser, 'password' => $password]);
    if ($login['status'] !== 200) {
        throw new RuntimeException('login failed');
    }$token = $login['json']['data']['token'];
    $kasirLogin = req($base.'/auth/login', '', ['username' => 'kasir1', 'password' => getenv('PURCHASING_TEST_KASIR_PASSWORD') ?: 'powergym-kasir-dev']);
    if ($kasirLogin['status'] !== 200) {
        throw new RuntimeException('kasir login failed');
    }$kasirToken = $kasirLogin['json']['data']['token'];
    // Cancel versus receiving, repeated with reversed request order.
    foreach ([['cancel', 'receive'], ['receive', 'cancel'], ['cancel', 'receive']] as $order) {
        $p = productFixture($run, $createdProducts);
        $r = approvedRequest($p->id_produk, 2, $admin, $owner, $requestIds);
        $pur = makePurchase($r, $p->id_produk, $supplier->id_supplier_produk, $admin, $purchaseIds, 2);
        $detail = $pur->details()->first();
        $cancel = ['url' => $base.'/pembelian-stok/'.$pur->id_pembelian_stok.'/cancel', 'token' => $token, 'body' => ['alasan_pembatalan' => 'P3B race']];
        $receive = ['url' => $base.'/pembelian-stok/'.$pur->id_pembelian_stok.'/penerimaan', 'token' => $token, 'body' => ['details' => [['id_detail_pembelian_stok' => $detail->id_detail_pembelian_stok, 'jumlah' => 1]]]];
        $out = parallelReq(array_map(fn ($x) => $x === 'cancel' ? $cancel : $receive, $order));
        $fresh = $pur->fresh(['receipts']);
        $cancelled = $fresh->status_pembelian === 'dibatalkan';
        $received = (int) DetailPenerimaanPembelian::where('id_detail_pembelian_stok', $detail->id_detail_pembelian_stok)->sum('jumlah');
        if ($cancelled && $received !== 0) {
            throw new RuntimeException('cancel/receive invariant failed');
        }if ($received > 0 && $cancelled) {
            throw new RuntimeException('received purchase was cancelled');
        }if ($p->fresh()->stok !== $received) {
            throw new RuntimeException('cancel/receive stock invariant failed');
        }echo "cancel versus receiving PASS ({$order[0]} first)\n";
    }
    /* Adjustment race scenarios are not supported by the current schema/service. */
    // Purchase versus product deactivation endpoint.
    $p = productFixture($run, $createdProducts);
    $r = approvedRequest($p->id_produk, 1, $admin, $owner, $requestIds);
    $purchaseBody = ['id_permintaan' => $r->id_permintaan, 'id_supplier_produk' => $supplier->id_supplier_produk, 'metode_pembayaran' => 'tunai', 'details' => [['id_produk' => $p->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 10]]];
    $out = parallelReq([['url' => $base.'/pembelian-stok', 'token' => $token, 'body' => $purchaseBody], ['url' => $base.'/produk/'.$p->id_produk.'/deactivate', 'token' => $token, 'body' => []]]);
    $p->refresh();
    $purchaseResponses = array_filter($out, fn ($x) => $x['status'] === 201);
    foreach ($purchaseResponses as $response) {
        if (isset($response['json']['data']['id_pembelian_stok'])) {
            $purchaseIds[] = $response['json']['data']['id_pembelian_stok'];
        }
    }$purchases = DB::table('detail_pembelian_stok')->where('id_produk', $p->id_produk)->count();
    if (count($purchaseResponses) === 0 && $purchases > 0) {
        throw new RuntimeException('inactive product purchase race invariant failed');
    }if ($purchases > 0 && $p->status_produk !== 'nonaktif') {
        throw new RuntimeException('deactivation race final state failed');
    }echo "purchase versus product deactivation PASS\n";
    echo "PHASE 3B concurrency invariants passed.\n";
} finally {
    if ($saleIds) {
        DB::table('detail_penjualan')->whereIn('id_penjualan', $saleIds)->delete();
        DB::table('penjualan')->whereIn('id_penjualan', $saleIds)->delete();
    }if ($purchaseIds) {
        $receiptIds = DB::table('penerimaan_pembelian')->whereIn('id_pembelian_stok', $purchaseIds)->pluck('id_penerimaan');
        DB::table('detail_penerimaan_pembelian')->whereIn('id_penerimaan', $receiptIds)->delete();
        DB::table('penerimaan_pembelian')->whereIn('id_penerimaan', $receiptIds)->delete();
        DB::table('detail_pembelian_stok')->whereIn('id_pembelian_stok', $purchaseIds)->delete();
        DB::table('pembelian_stok')->whereIn('id_pembelian_stok', $purchaseIds)->delete();
    }if ($requestIds) {
        DB::table('detail_permintaan_pembelian')->whereIn('id_permintaan', $requestIds)->delete();
        DB::table('permintaan_pembelian')->whereIn('id_permintaan', $requestIds)->delete();
    }if ($createdProducts) {
        DB::table('produk')->whereIn('id_produk', $createdProducts)->delete();
    }
}
