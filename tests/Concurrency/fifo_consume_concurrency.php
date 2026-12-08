<?php

use App\Models\DetailPembelianStok;
use App\Models\DetailPenerimaanPembelian;
use App\Models\PembelianStok;
use App\Models\PenerimaanPembelian;
use App\Models\PermintaanPembelian;
use App\Models\Produk;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.mysql.database') !== env('CONCURRENCY_TEST_DATABASE', 'power_gym_simplified_test')) {
    fwrite(STDERR, "Refusing unexpected concurrency database.\n");
    exit(2);
}
$run = bin2hex(random_bytes(5));
$admin = DB::table('pengguna')->where('username', 'admin1')->value('id_pengguna');
$owner = DB::table('pengguna')->where('username', 'owner')->value('id_pengguna');
$supplier = DB::table('supplier_produk')->value('id_supplier_produk');
$product = Produk::create(['id_kategori_produk' => DB::table('kategori_produk')->value('id_kategori_produk'), 'kode_produk' => 'FC-'.$run, 'nama_produk' => 'FIFO concurrency '.$run, 'harga' => 1, 'stok_minimum' => 0, 'stok_maksimum' => 100, 'status_produk' => 'aktif']);
$request = PermintaanPembelian::create(['id_pengaju' => $admin, 'id_penyetuju' => $owner, 'kode_permintaan' => 'FQ-'.$run, 'tanggal_permintaan' => '2026-01-01 08:00:00', 'status_permintaan' => 'disetujui', 'tanggal_persetujuan' => '2026-01-01 08:00:00']);
$purchase = PembelianStok::create(['id_permintaan' => $request->id_permintaan, 'id_supplier_produk' => $supplier, 'id_pengguna' => $admin, 'kode_pembelian' => 'FQ-'.$run, 'tanggal_pembelian' => '2026-02-01 08:00:00', 'metode_pembayaran' => 'tunai', 'status_pembayaran' => 'belum_lunas', 'total_harga' => 120, 'status_penerimaan' => 'selesai_diterima']);
$detail = DetailPembelianStok::create(['id_pembelian_stok' => $purchase->id_pembelian_stok, 'id_produk' => $product->id_produk, 'jumlah' => 6, 'harga_beli_satuan' => 20, 'subtotal' => 120]);
$receipt = PenerimaanPembelian::create(['id_pembelian_stok' => $purchase->id_pembelian_stok, 'id_penerima' => $admin, 'kode_penerimaan' => 'FR-'.$run, 'tanggal_penerimaan' => '2026-02-01 08:00:00']);
$batch = DetailPenerimaanPembelian::create(['id_penerimaan' => $receipt->id_penerimaan, 'id_detail_pembelian_stok' => $detail->id_detail_pembelian_stok, 'jumlah' => 6, 'qty_tersisa' => 6]);
DB::table('produk')->where('id_produk', $product->id_produk)->update(['stok' => 6]);
$dir = sys_get_temp_dir().'/fifo-'.$run;
mkdir($dir);
$go = $dir.'/go';
$workers = [];
$pipes = [];
try {
    for ($i = 1; $i <= 2; $i++) {
        $cmd = [PHP_BINARY, __DIR__.'/fifo_consume_worker.php', $run, (string) $product->id_produk, '6', $dir.'/ready'.$i, $go, $dir.'/result'.$i];
        $proc = proc_open($cmd, [1 => ['file', $dir.'/stdout'.$i, 'w'], 2 => ['file', $dir.'/stderr'.$i, 'w']], $pipe);
        if (! is_resource($proc)) {
            throw new RuntimeException('Cannot start worker.');
        }$workers[$i] = $proc;
    }$deadline = microtime(true) + 30;
    while ((! is_file($dir.'/ready1') || ! is_file($dir.'/ready2')) && microtime(true) < $deadline) {
        usleep(10000);
    }if (! is_file($dir.'/ready1') || ! is_file($dir.'/ready2')) {
        throw new RuntimeException('Workers did not reach barrier.');
    }file_put_contents($go, 'go');
    foreach ($workers as $proc) {
        proc_close($proc);
    }$results = [json_decode(file_get_contents($dir.'/result1'), true), json_decode(file_get_contents($dir.'/result2'), true)];
    $success = array_filter($results, fn ($r) => $r['ok']);
    $failed = array_filter($results, fn ($r) => ! $r['ok']);
    echo 'FIFO process concurrency: '.json_encode(['success' => count($success), 'failed' => count($failed)])."\n";
    if (count($success) !== 1 || count($failed) !== 1) {
        throw new RuntimeException('Expected one successful and one rolled-back consumption.');
    }$product->refresh();
    $batch->refresh();
    if ($product->stok !== 0 || $batch->qty_tersisa !== 0) {
        throw new RuntimeException('FIFO final invariant failed.');
    }echo "FIFO process concurrency invariants passed.\n";
} finally {
    foreach ($workers as $proc) {
        if (is_resource($proc)) {
            proc_terminate($proc);
        }
    }DB::table('detail_penerimaan_pembelian')->where('id_penerimaan', $receipt->id_penerimaan)->delete();
    $receipt->delete();
    $detail->delete();
    $purchase->delete();
    DB::table('permintaan_pembelian')->where('id_permintaan', $request->id_permintaan)->delete();
    $product->delete();
    if (is_dir($dir ?? '')) {
        foreach (glob($dir.'/*') as $file) {
            unlink($file);
        }rmdir($dir);
    }
}
