<?php

namespace Tests\Feature;

use App\Models\DetailPembelianStok;
use App\Models\DetailPenerimaanPembelian;
use App\Models\PembelianStok;
use App\Models\PenerimaanPembelian;
use App\Models\Pengguna;
use App\Models\PermintaanPembelian;
use App\Models\Produk;
use App\Models\SupplierProduk;
use App\Services\InventoryPurchasingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SimplifiedInventoryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_product_create_initializes_quantity_and_update_cannot_change_it(): void
    {
        $category = (int) \DB::table('kategori_produk')->value('id_kategori_produk');

        $created = $this->asAdmin()->postJson('/api/v1/produk', [
            'id_kategori_produk' => $category,
            'nama_produk' => 'Simplified stock '.uniqid(),
            'harga' => 100,
            'stok' => 7,
            'stok_minimum' => 0,
            'stok_maksimum' => 100,
            'status_produk' => 'aktif',
        ])->assertCreated()->assertJsonPath('data.stok', 7);

        $productId = (int) $created->json('data.id_produk');
        $this->asAdmin()->putJson('/api/v1/produk/'.$productId, [
            'nama_produk' => 'Renamed simplified stock',
            'stok' => 99,
        ])->assertUnprocessable();

        $this->assertSame(7, (int) Produk::findOrFail($productId)->stok);
    }

    public function test_unpriced_initial_stock_can_be_consumed_without_fake_hpp(): void
    {
        $product = Produk::firstOrFail();
        $product->update(['stok' => 4]);

        $result = app(InventoryPurchasingService::class)->consume($product->id_produk, 3);

        $this->assertSame(3, $result['quantity']);
        $this->assertFalse($result['hpp_complete']);
        $this->assertNull($result['hpp_satuan']);
        $this->assertSame(1, (int) $product->fresh()->stok);
    }

    public function test_fifo_consumes_purchase_batches_and_keeps_stock_consistent(): void
    {
        $product = Produk::firstOrFail();
        $product->update(['stok' => 7]);
        $adminId = Pengguna::where('username', 'admin1')->value('id_pengguna');
        $supplierId = SupplierProduk::firstOrFail()->id_supplier_produk;
        $request = PermintaanPembelian::create([
            'id_pengaju' => $adminId,
            'kode_permintaan' => 'SIM-FIFO-'.uniqid(),
            'tanggal_permintaan' => '2026-01-01 08:00:00',
            'status_permintaan' => 'disetujui',
        ]);
        $purchase = PembelianStok::create([
            'id_permintaan' => $request->id_permintaan,
            'id_supplier_produk' => $supplierId,
            'id_pengguna' => $adminId,
            'kode_pembelian' => 'SIM-PUR-'.uniqid(),
            'tanggal_pembelian' => '2026-01-01 08:00:00',
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'belum_lunas',
            'total_harga' => 50,
            'status_penerimaan' => 'selesai_diterima',
            'status_pembelian' => 'dipesan',
        ]);
        $detail = DetailPembelianStok::create([
            'id_pembelian_stok' => $purchase->id_pembelian_stok,
            'id_produk' => $product->id_produk,
            'jumlah' => 2,
            'harga_beli_satuan' => 25,
            'subtotal' => 50,
        ]);
        $receipt = PenerimaanPembelian::create([
            'id_pembelian_stok' => $purchase->id_pembelian_stok,
            'id_penerima' => $adminId,
            'kode_penerimaan' => 'SIM-RCV-'.uniqid(),
            'tanggal_penerimaan' => '2026-01-02 08:00:00',
        ]);
        $batch = DetailPenerimaanPembelian::create([
            'id_penerimaan' => $receipt->id_penerimaan,
            'id_detail_pembelian_stok' => $detail->id_detail_pembelian_stok,
            'jumlah' => 2,
            'qty_tersisa' => 2,
        ]);

        $result = app(InventoryPurchasingService::class)->consume($product->id_produk, 3);

        $this->assertFalse($result['hpp_complete']);
        $this->assertNull($result['hpp_satuan']);
        $this->assertSame(2, (int) $batch->fresh()->qty_tersisa);
        $this->assertSame(4, (int) $product->fresh()->stok);
    }

    private function asAdmin(): self
    {
        return $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum');
    }
}
