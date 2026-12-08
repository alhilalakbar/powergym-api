<?php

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

$base = getenv('MAXIMUM_STOCK_TEST_URL') ?: 'http://127.0.0.1:8100/api/v1';
$password = getenv('MAXIMUM_STOCK_TEST_PASSWORD') ?: 'powergym-admin-dev';
$admin = DB::table('pengguna')->where('username', 'admin1')->value('id_pengguna');
$owner = DB::table('pengguna')->where('username', 'owner')->value('id_pengguna');
$supplier = SupplierProduk::where('status_supplier', 'aktif')->firstOrFail();
$suffix = bin2hex(random_bytes(5));
$productIds = [];
$requestIds = [];
$purchaseIds = [];

function maxStockRequest(string $url, string $token, array $body): array
{
    $c = curl_init($url);
    curl_setopt_array($c, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer '.$token, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($body),
        CURLOPT_TIMEOUT => 60,
    ]);
    $bodyText = curl_exec($c);
    $response = ['status' => (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'json' => json_decode($bodyText ?: '', true)];
    curl_close($c);

    return $response;
}

function maxStockParallel(array $requests): array
{
    $multi = curl_multi_init();
    $handles = [];
    foreach ($requests as $key => $request) {
        $c = curl_init($request['url']);
        curl_setopt_array($c, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer '.$request['token'], 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($request['body']),
            CURLOPT_TIMEOUT => 60,
        ]);
        curl_multi_add_handle($multi, $c);
        $handles[$key] = $c;
    }
    do {
        $running = 0;
        curl_multi_exec($multi, $running);
        if ($running) {
            curl_multi_select($multi, 1);
        }
    } while ($running);
    $results = [];
    foreach ($handles as $key => $c) {
        $results[$key] = ['status' => (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'json' => json_decode(curl_multi_getcontent($c) ?: '', true)];
        curl_multi_remove_handle($multi, $c);
        curl_close($c);
    }
    curl_multi_close($multi);

    return $results;
}

function maxStockProduct(string $suffix, int $index, array &$ids): Produk
{
    $product = Produk::create([
        'id_kategori_produk' => DB::table('kategori_produk')->value('id_kategori_produk'),
        'kode_produk' => "MSC-{$suffix}-{$index}",
        'nama_produk' => 'Maximum stock concurrency',
        'harga' => 10,
        'stok' => 0,
        'stok_minimum' => 0,
        'stok_maksimum' => 10,
        'status_produk' => 'aktif',
    ]);
    $ids[] = $product->id_produk;

    return $product;
}

function maxStockApprovedRequest(int $admin, int $owner, int $productId, int $quantity, array &$ids): PermintaanPembelian
{
    $request = PermintaanPembelian::create([
        'id_pengaju' => $admin,
        'id_penyetuju' => $owner,
        'kode_permintaan' => 'MSC-'.bin2hex(random_bytes(4)),
        'tanggal_permintaan' => now('Asia/Jakarta'),
        'tanggal_persetujuan' => now('Asia/Jakarta'),
        'status_permintaan' => 'disetujui',
    ]);
    $ids[] = $request->id_permintaan;
    DB::table('detail_permintaan_pembelian')->insert([
        'id_permintaan' => $request->id_permintaan,
        'id_produk' => $productId,
        'jumlah_diminta' => $quantity,
        'jumlah_disetujui' => $quantity,
    ]);

    return $request;
}

function maxStockSnapshot(int $productId): array
{
    $product = Produk::findOrFail($productId);
    $requestReservation = 0;
    $requests = DB::table('detail_permintaan_pembelian as dpr')
        ->join('permintaan_pembelian as pr', 'pr.id_permintaan', '=', 'dpr.id_permintaan')
        ->where('dpr.id_produk', $productId)
        ->whereIn('pr.status_permintaan', ['pending', 'disetujui'])
        ->get(['dpr.id_permintaan', 'dpr.jumlah_diminta', 'dpr.jumlah_disetujui', 'pr.status_permintaan']);
    foreach ($requests as $request) {
        $requestQuantity = $request->status_permintaan === 'pending'
            ? (int) $request->jumlah_diminta
            : (int) ($request->jumlah_disetujui ?? 0);
        $realized = (int) DB::table('detail_pembelian_stok as dps')
            ->join('pembelian_stok as ps', 'ps.id_pembelian_stok', '=', 'dps.id_pembelian_stok')
            ->where('ps.id_permintaan', $request->id_permintaan)
            ->whereIn('ps.status_pembelian', ['draft', 'dipesan'])
            ->where('dps.id_produk', $productId)
            ->sum('dps.jumlah');
        $requestReservation += max(0, $requestQuantity - $realized);
    }
    $draftReservation = (int) DB::table('detail_pembelian_stok as dps')
        ->join('pembelian_stok as ps', 'ps.id_pembelian_stok', '=', 'dps.id_pembelian_stok')
        ->where('ps.status_pembelian', 'draft')
        ->where('dps.id_produk', $productId)
        ->sum('dps.jumlah');
    $orderedOutstanding = 0;
    $orderedDetails = DB::table('detail_pembelian_stok as dps')
        ->join('pembelian_stok as ps', 'ps.id_pembelian_stok', '=', 'dps.id_pembelian_stok')
        ->where('ps.status_pembelian', 'dipesan')
        ->where('dps.id_produk', $productId)
        ->get(['dps.id_detail_pembelian_stok', 'dps.jumlah']);
    foreach ($orderedDetails as $detail) {
        $received = (int) DB::table('detail_penerimaan_pembelian')
            ->where('id_detail_pembelian_stok', $detail->id_detail_pembelian_stok)
            ->sum('jumlah');
        $orderedOutstanding += max(0, (int) $detail->jumlah - $received);
    }
    $totalReserved = $requestReservation + $draftReservation + $orderedOutstanding;

    return [
        'stok_fisik' => (int) $product->stok,
        'stok_maksimum' => (int) $product->stok_maksimum,
        'purchase_request_reservation' => $requestReservation,
        'draft_reservation' => $draftReservation,
        'ordered_outstanding' => $orderedOutstanding,
        'total_reserved' => $totalReserved,
        'capacity' => (int) $product->stok_maksimum - ((int) $product->stok + $totalReserved),
    ];
}

try {
    $login = maxStockRequest($base.'/auth/login', '', ['username' => 'admin1', 'password' => $password]);
    if ($login['status'] !== 200) {
        throw new RuntimeException('login failed');
    }
    $token = $login['json']['data']['token'];

    // Same transaction shape with opposite product payload order.
    $p1 = maxStockProduct($suffix, 1, $productIds);
    $p2 = maxStockProduct($suffix, 2, $productIds);
    $payload = static fn (Produk $first, Produk $second): array => [
        'details' => [
            ['id_produk' => $first->id_produk, 'jumlah_diminta' => 3],
            ['id_produk' => $second->id_produk, 'jumlah_diminta' => 3],
        ],
    ];
    $opposite = maxStockParallel([
        ['url' => $base.'/permintaan-pembelian', 'token' => $token, 'body' => $payload($p1, $p2)],
        ['url' => $base.'/permintaan-pembelian', 'token' => $token, 'body' => $payload($p2, $p1)],
    ]);
    foreach ($opposite as $result) {
        if (isset($result['json']['data']['id_permintaan'])) {
            $requestIds[] = (int) $result['json']['data']['id_permintaan'];
        }
    }
    $successes = array_filter($opposite, fn ($result) => $result['status'] === 201);
    if (count($successes) !== 2) {
        throw new RuntimeException('opposite product order deadlock/order invariant failed: '.json_encode($opposite));
    }
    foreach ([$p1, $p2] as $product) {
        $reserved = (int) DB::table('detail_permintaan_pembelian')->where('id_produk', $product->id_produk)->sum('jumlah_diminta');
        if ($reserved > (int) $product->stok_maksimum) {
            throw new RuntimeException('opposite product order oversubscription invariant failed');
        }
    }
    echo "opposite product order PASS\n";

    // Request creation races with draft creation for the same approved request.
    $product = maxStockProduct($suffix, 3, $productIds);
    $approved = maxStockApprovedRequest($admin, $owner, $product->id_produk, 6, $requestIds);
    $draftBody = [
        'id_permintaan' => $approved->id_permintaan,
        'id_supplier_produk' => $supplier->id_supplier_produk,
        'metode_pembayaran' => 'tunai',
        'details' => [['id_produk' => $product->id_produk, 'jumlah' => 6, 'harga_beli_satuan' => 10]],
    ];
    $race = maxStockParallel([
        ['url' => $base.'/permintaan-pembelian', 'token' => $token, 'body' => ['details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 4]]]],
        ['url' => $base.'/pembelian-stok', 'token' => $token, 'body' => $draftBody],
    ]);
    foreach ($race as $result) {
        if ($result['status'] !== 201) {
            throw new RuntimeException('request versus draft HTTP result failed: '.json_encode($race));
        }
        if (isset($result['json']['data']['id_permintaan'])) {
            $requestIds[] = (int) $result['json']['data']['id_permintaan'];
        }
    }
    $purchaseResponse = array_filter($race, fn ($result) => $result['status'] === 201 && isset($result['json']['data']['id_pembelian_stok']));
    foreach ($purchaseResponse as $result) {
        $purchaseIds[] = $result['json']['data']['id_pembelian_stok'];
    }
    if (count($purchaseResponse) !== 1) {
        throw new RuntimeException('request versus draft race returned unexpected purchase result: '.json_encode($race));
    }
    $draftSnapshot = maxStockSnapshot($product->id_produk);
    if ($draftSnapshot['draft_reservation'] !== 6
        || $draftSnapshot['ordered_outstanding'] !== 0
        || $draftSnapshot['purchase_request_reservation'] !== 4
        || $draftSnapshot['total_reserved'] !== 10
        || $draftSnapshot['stok_maksimum'] < $draftSnapshot['stok_fisik'] + $draftSnapshot['total_reserved']) {
        throw new RuntimeException('request versus draft reservation invariant failed: '.json_encode($draftSnapshot));
    }
    echo "request versus draft PASS\n";

    // Request creation races with receiving an existing ordered purchase.
    $receivingProduct = maxStockProduct($suffix, 4, $productIds);
    $receivingRequest = maxStockApprovedRequest($admin, $owner, $receivingProduct->id_produk, 4, $requestIds);
    $purchaseId = DB::table('pembelian_stok')->insertGetId([
        'id_permintaan' => $receivingRequest->id_permintaan,
        'id_supplier_produk' => $supplier->id_supplier_produk,
        'id_pengguna' => $admin,
        'kode_pembelian' => 'MSC-'.bin2hex(random_bytes(4)),
        'tanggal_pembelian' => now('Asia/Jakarta'),
        'metode_pembayaran' => 'tunai',
        'status_pembayaran' => 'belum_lunas',
        'total_harga' => 40,
        'status_penerimaan' => 'belum_diterima',
        'status_pembelian' => 'dipesan',
    ]);
    $purchaseIds[] = $purchaseId;
    $detailId = DB::table('detail_pembelian_stok')->insertGetId([
        'id_pembelian_stok' => $purchaseId,
        'id_produk' => $receivingProduct->id_produk,
        'jumlah' => 4,
        'harga_beli_satuan' => 10,
        'subtotal' => 40,
    ]);
    $race = maxStockParallel([
        ['url' => $base.'/permintaan-pembelian', 'token' => $token, 'body' => ['details' => [['id_produk' => $receivingProduct->id_produk, 'jumlah_diminta' => 4]]]],
        ['url' => $base.'/pembelian-stok/'.$purchaseId.'/penerimaan', 'token' => $token, 'body' => ['details' => [['id_detail_pembelian_stok' => $detailId, 'jumlah' => 4]]]],
    ]);
    foreach ($race as $result) {
        if ($result['status'] !== 201) {
            throw new RuntimeException('request versus receiving HTTP result failed: '.json_encode($race));
        }
        if (isset($result['json']['data']['id_permintaan'])) {
            $requestIds[] = (int) $result['json']['data']['id_permintaan'];
        }
    }
    $receipts = (int) DB::table('detail_penerimaan_pembelian')->where('id_detail_pembelian_stok', $detailId)->sum('jumlah');
    $stock = (int) $receivingProduct->fresh()->stok;
    if ($receipts !== 4 || $stock !== 4) {
        throw new RuntimeException('request versus receiving stock invariant failed');
    }
    $receivingSnapshot = maxStockSnapshot($receivingProduct->id_produk);
    if ($receivingSnapshot['ordered_outstanding'] !== 0
        || $receivingSnapshot['stok_fisik'] !== 4
        || $receivingSnapshot['purchase_request_reservation'] !== 4
        || $receivingSnapshot['total_reserved'] !== 4
        || $receivingSnapshot['stok_maksimum'] < $receivingSnapshot['stok_fisik'] + $receivingSnapshot['total_reserved']) {
        throw new RuntimeException('request versus receiving reservation invariant failed: '.json_encode($receivingSnapshot));
    }
    echo "request versus receiving PASS\n";
    echo "maximum stock reservation concurrency invariants passed.\n";
} finally {
    $receiptIds = $purchaseIds ? DB::table('penerimaan_pembelian')->whereIn('id_pembelian_stok', $purchaseIds)->pluck('id_penerimaan') : collect();
    if ($receiptIds->isNotEmpty()) {
        DB::table('detail_penerimaan_pembelian')->whereIn('id_penerimaan', $receiptIds)->delete();
        DB::table('penerimaan_pembelian')->whereIn('id_penerimaan', $receiptIds)->delete();
    }
    if ($purchaseIds) {
        DB::table('detail_pembelian_stok')->whereIn('id_pembelian_stok', $purchaseIds)->delete();
        DB::table('pembelian_stok')->whereIn('id_pembelian_stok', $purchaseIds)->delete();
    }
    if ($requestIds) {
        DB::table('detail_permintaan_pembelian')->whereIn('id_permintaan', $requestIds)->delete();
        DB::table('permintaan_pembelian')->whereIn('id_permintaan', $requestIds)->delete();
    }
    if ($productIds) {
        $orphanRequestIds = DB::table('detail_permintaan_pembelian')
            ->whereIn('id_produk', $productIds)
            ->pluck('id_permintaan')
            ->all();
        if ($orphanRequestIds) {
            DB::table('detail_permintaan_pembelian')->whereIn('id_permintaan', $orphanRequestIds)->delete();
            DB::table('permintaan_pembelian')->whereIn('id_permintaan', $orphanRequestIds)->delete();
        }
        DB::table('produk')->whereIn('id_produk', $productIds)->delete();
    }
}
