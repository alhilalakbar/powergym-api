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
if (! str_starts_with((string) config('database.connections.mysql.database'), 'power_gym_test')) {
    fwrite(STDERR, "Refusing non-test database.\n");
    exit(2);
}
$base = getenv('INVENTORY_TEST_URL') ?: 'http://127.0.0.1:8100/api/v1';
$username = getenv('CONCURRENCY_TEST_USERNAME') ?: 'admin1';
$password = getenv('CONCURRENCY_TEST_PASSWORD') ?: 'powergym-admin-dev';
$suffix = bin2hex(random_bytes(5));
$product = Produk::firstOrFail();
$supplier = SupplierProduk::firstOrFail();
$admin = DB::table('pengguna')->where('username', 'admin1')->value('id_pengguna');
$owner = DB::table('pengguna')->where('username', 'owner')->value('id_pengguna');
$requestIds = [];
$purchaseIds = [];
$receiptIds = [];
function httpReq(string $url, string $token, array $body): array
{
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer '.$token, 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_TIMEOUT => 60]);
    $text = curl_exec($c);
    $r = ['status' => (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'json' => json_decode($text ?: '', true), 'error' => curl_error($c)];
    curl_close($c);

    return $r;
}
function parallel(array $items): array
{
    $m = curl_multi_init();
    $h = [];
    foreach ($items as $k => $x) {
        $c = curl_init($x['url']);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer '.$x['token'], 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($x['body']), CURLOPT_TIMEOUT => 60]);
        curl_multi_add_handle($m, $c);
        $h[$k] = $c;
    }do {
        $run = 0;
        curl_multi_exec($m, $run);
        if ($run) {
            curl_multi_select($m, 1);
        }
    } while ($run);
    $out = [];
    foreach ($h as $k => $c) {
        $out[$k] = ['status' => (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'json' => json_decode(curl_multi_getcontent($c) ?: '', true)];
        curl_multi_remove_handle($m, $c);
        curl_close($c);
    }curl_multi_close($m);

    return $out;
}
function show(string $name, array $r): void
{
    echo $name.': '.json_encode(array_count_values(array_map(fn ($x) => $x['status'], $r))).' (parallel requests: '.count($r).")\n";
}
try {
    $login = httpReq($base.'/auth/login', '', ['username' => $username, 'password' => $password]);
    if ($login['status'] !== 200) {
        throw new RuntimeException('login failed');
    }$token = $login['json']['data']['token'];
    // Counter: independent requests are sent as one curl_multi batch.
    $req = [];
    for ($i = 0; $i < 10; $i++) {
        $req[] = ['url' => $base.'/permintaan-pembelian', 'token' => $token, 'body' => ['alasan' => 'concurrency-'.$suffix, 'details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 1]]]];
    }
    $before = (int) DB::table('counter_kode')->where(['jenis_kode' => 'PRQ', 'tanggal_kode' => now('Asia/Jakarta')->toDateString()])->value('nilai_terakhir');
    $out = parallel($req);
    show('counter PRQ', $out);
    $ok = array_filter($out, fn ($x) => $x['status'] === 201);
    if (count($ok) !== 10) {
        throw new RuntimeException('counter scenario failed');
    }foreach ($ok as $x) {
        $requestIds[] = $x['json']['data']['id_permintaan'];
    }$after = (int) DB::table('counter_kode')->where(['jenis_kode' => 'PRQ', 'tanggal_kode' => now('Asia/Jakarta')->toDateString()])->value('nilai_terakhir');
    if ($after !== $before + 10) {
        throw new RuntimeException('counter database invariant failed');
    }
    // Purchase confirmation race: drafts do not consume quota until confirmed.
    $pr = PermintaanPembelian::create(['id_pengaju' => $admin, 'kode_permintaan' => 'FP-'.$suffix, 'tanggal_permintaan' => now(), 'status_permintaan' => 'disetujui', 'id_penyetuju' => $owner, 'tanggal_persetujuan' => now()]);
    $requestIds[] = $pr->id_permintaan;
    DB::table('detail_permintaan_pembelian')->insert(['id_permintaan' => $pr->id_permintaan, 'id_produk' => $product->id_produk, 'jumlah_diminta' => 10, 'jumlah_disetujui' => 10]);
    $purchaseBody = fn (int $qty) => ['id_permintaan' => $pr->id_permintaan, 'id_supplier_produk' => $supplier->id_supplier_produk, 'metode_pembayaran' => 'tunai', 'details' => [['id_produk' => $product->id_produk, 'jumlah' => $qty, 'harga_beli_satuan' => 1]]];
    $drafts = [];
    foreach ([7, 4] as $quantity) {
        $created = httpReq($base.'/pembelian-stok', $token, $purchaseBody($quantity));
        if ($created['status'] !== 201) {
            throw new RuntimeException('draft setup failed: '.json_encode($created));
        }$drafts[] = $created['json']['data'];
        $purchaseIds[] = $created['json']['data']['id_pembelian_stok'];
    }$out = parallel(array_map(fn ($draft) => ['url' => $base.'/pembelian-stok/'.$draft['id_pembelian_stok'].'/confirm', 'token' => $token, 'body' => []], $drafts));
    show('purchase confirmation quota race', $out);
    $confirmed = array_filter($out, fn ($x) => $x['status'] === 200);
    $totalConfirmed = (int) PembelianStok::where('id_permintaan', $pr->id_permintaan)->where('status_pembelian', 'dipesan')->with('details')->get()->sum(fn ($p) => $p->details->sum('jumlah'));
    if (count($confirmed) !== 1 || $totalConfirmed > 10) {
        throw new RuntimeException('purchase confirmation quota invariant failed');
    }
    // Receipt race: two full receipt requests for one ordered unit.
    $pr = PermintaanPembelian::create(['id_pengaju' => $admin, 'kode_permintaan' => 'FIX-'.$suffix, 'tanggal_permintaan' => now(), 'status_permintaan' => 'disetujui', 'id_penyetuju' => $owner, 'tanggal_persetujuan' => now()]);
    $requestIds[] = $pr->id_permintaan;
    DB::table('detail_permintaan_pembelian')->insert(['id_permintaan' => $pr->id_permintaan, 'id_produk' => $product->id_produk, 'jumlah_diminta' => 3, 'jumlah_disetujui' => 3]);
    $pur = PurchasingHelper::make($pr->id_permintaan, $admin, $supplier->id_supplier_produk, $product->id_produk, 3);
    $purchaseIds[] = $pur->id_pembelian_stok;
    $detail = $pur->details()->first();
    $rcvBefore = (int) DB::table('counter_kode')->where(['jenis_kode' => 'RCV', 'tanggal_kode' => now('Asia/Jakarta')->toDateString()])->value('nilai_terakhir');
    $out = parallel([['url' => $base.'/pembelian-stok/'.$pur->id_pembelian_stok.'/penerimaan', 'token' => $token, 'body' => ['details' => [['id_detail_pembelian_stok' => $detail->id_detail_pembelian_stok, 'jumlah' => 1]]]], ['url' => $base.'/pembelian-stok/'.$pur->id_pembelian_stok.'/penerimaan', 'token' => $token, 'body' => ['details' => [['id_detail_pembelian_stok' => $detail->id_detail_pembelian_stok, 'jumlah' => 2]]]]]);
    show('receipt partial race', $out);
    $rcvAfter = (int) DB::table('counter_kode')->where(['jenis_kode' => 'RCV', 'tanggal_kode' => now('Asia/Jakarta')->toDateString()])->value('nilai_terakhir');
    if (count(array_filter($out, fn ($x) => $x['status'] === 201)) !== 2 || $rcvAfter !== $rcvBefore + 2 || (int) DetailPenerimaanPembelian::where('id_detail_pembelian_stok', $detail->id_detail_pembelian_stok)->sum('jumlah') !== 3) {
        throw new RuntimeException('partial receipt invariant failed');
    }
    $pr = PermintaanPembelian::create(['id_pengaju' => $admin, 'kode_permintaan' => 'OV-'.$suffix, 'tanggal_permintaan' => now(), 'status_permintaan' => 'disetujui', 'id_penyetuju' => $owner, 'tanggal_persetujuan' => now()]);
    $requestIds[] = $pr->id_permintaan;
    DB::table('detail_permintaan_pembelian')->insert(['id_permintaan' => $pr->id_permintaan, 'id_produk' => $product->id_produk, 'jumlah_diminta' => 1, 'jumlah_disetujui' => 1]);
    $pur = PurchasingHelper::make($pr->id_permintaan, $admin, $supplier->id_supplier_produk, $product->id_produk);
    $purchaseIds[] = $pur->id_pembelian_stok;
    $detail = $pur->details()->first();
    $body = ['details' => [['id_detail_pembelian_stok' => $detail->id_detail_pembelian_stok, 'jumlah' => 1]]];
    $out = parallel([['url' => $base.'/pembelian-stok/'.$pur->id_pembelian_stok.'/penerimaan', 'token' => $token, 'body' => $body], ['url' => $base.'/pembelian-stok/'.$pur->id_pembelian_stok.'/penerimaan', 'token' => $token, 'body' => $body]]);
    show('receipt oversubscription', $out);
    if (count(array_filter($out, fn ($x) => $x['status'] === 201)) !== 1 || (int) DetailPenerimaanPembelian::where('id_detail_pembelian_stok', $detail->id_detail_pembelian_stok)->sum('jumlah') !== 1) {
        throw new RuntimeException('receipt invariant failed');
    }
    echo "HTTP inventory concurrency invariants passed.\n";
} finally {
    if ($purchaseIds) {
        $receiptRows = DB::table('detail_penerimaan_pembelian')->join('penerimaan_pembelian', 'penerimaan_pembelian.id_penerimaan', '=', 'detail_penerimaan_pembelian.id_penerimaan')->join('detail_pembelian_stok', 'detail_pembelian_stok.id_detail_pembelian_stok', '=', 'detail_penerimaan_pembelian.id_detail_pembelian_stok')->whereIn('penerimaan_pembelian.id_pembelian_stok', $purchaseIds)->get(['detail_pembelian_stok.id_produk', 'detail_penerimaan_pembelian.jumlah']);
        foreach ($receiptRows as $row) {
            DB::table('produk')->where('id_produk', $row->id_produk)->decrement('stok', $row->jumlah);
        }$receiptIds = DB::table('penerimaan_pembelian')->whereIn('id_pembelian_stok', $purchaseIds)->pluck('id_penerimaan')->all();
        if ($receiptIds) {
            DB::table('detail_penerimaan_pembelian')->whereIn('id_penerimaan', $receiptIds)->delete();
            DB::table('penerimaan_pembelian')->whereIn('id_penerimaan', $receiptIds)->delete();
        }DB::table('detail_pembelian_stok')->whereIn('id_pembelian_stok', $purchaseIds)->delete();
        DB::table('pembelian_stok')->whereIn('id_pembelian_stok', $purchaseIds)->delete();
    }if ($requestIds) {
        DB::table('detail_permintaan_pembelian')->whereIn('id_permintaan', $requestIds)->delete();
        DB::table('permintaan_pembelian')->whereIn('id_permintaan', $requestIds)->delete();
    }
}

final class PurchasingHelper
{
    public static function make(int $requestId, int $userId, int $supplierId, int $productId, int $quantity = 1): PembelianStok
    {
        $p = PurchasingHelper::code();
        $id = DB::table('pembelian_stok')->insertGetId(['id_permintaan' => $requestId, 'id_supplier_produk' => $supplierId, 'id_pengguna' => $userId, 'kode_pembelian' => $p, 'tanggal_pembelian' => now(), 'metode_pembayaran' => 'tunai', 'status_pembayaran' => 'belum_lunas', 'total_harga' => $quantity, 'status_penerimaan' => 'belum_diterima', 'status_pembelian' => 'dipesan']);
        $purchase = PembelianStok::findOrFail($id);
        DetailPembelianStok::create(['id_pembelian_stok' => $id, 'id_produk' => $productId, 'jumlah' => $quantity, 'harga_beli_satuan' => 1, 'subtotal' => $quantity]);

        return $purchase->fresh();
    }

    private static function code(): string
    {
        return 'FIX-'.bin2hex(random_bytes(4));
    }
}
