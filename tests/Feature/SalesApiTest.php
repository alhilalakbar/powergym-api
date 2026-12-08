<?php

namespace Tests\Feature;

use App\Models\DetailPembelianStok;
use App\Models\DetailPenerimaanPembelian;
use App\Models\DetailPenjualan;
use App\Models\Membership;
use App\Models\PembelianStok;
use App\Models\PenerimaanPembelian;
use App\Models\Pengguna;
use App\Models\Penjualan;
use App\Models\PermintaanPembelian;
use App\Models\Produk;
use App\Models\RfidCard;
use App\Models\SupplierProduk;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class SalesApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $product = Produk::where('kode_produk', 'PRD-0001')->firstOrFail();
        $admin = Pengguna::where('username', 'admin1')->firstOrFail();
        $request = PermintaanPembelian::create(['id_pengaju' => $admin->id_pengguna, 'kode_permintaan' => 'SLS-REQ-'.uniqid(), 'tanggal_permintaan' => now('Asia/Jakarta'), 'status_permintaan' => 'disetujui']);
        $purchase = PembelianStok::create(['id_permintaan' => $request->id_permintaan, 'id_supplier_produk' => SupplierProduk::firstOrFail()->id_supplier_produk, 'id_pengguna' => $admin->id_pengguna, 'kode_pembelian' => 'SLS-PUR-'.uniqid(), 'tanggal_pembelian' => now('Asia/Jakarta'), 'metode_pembayaran' => 'tunai', 'status_pembayaran' => 'belum_lunas', 'total_harga' => 10000, 'status_penerimaan' => 'selesai_diterima', 'status_pembelian' => 'dipesan']);
        $purchaseDetail = DetailPembelianStok::create(['id_pembelian_stok' => $purchase->id_pembelian_stok, 'id_produk' => $product->id_produk, 'jumlah' => 100, 'harga_beli_satuan' => 100, 'subtotal' => 10000]);
        $receipt = PenerimaanPembelian::create(['id_pembelian_stok' => $purchase->id_pembelian_stok, 'id_penerima' => $admin->id_pengguna, 'kode_penerimaan' => 'SLS-RCV-'.uniqid(), 'tanggal_penerimaan' => now('Asia/Jakarta')]);
        DetailPenerimaanPembelian::create(['id_penerimaan' => $receipt->id_penerimaan, 'id_detail_pembelian_stok' => $purchaseDetail->id_detail_pembelian_stok, 'jumlah' => 100, 'qty_tersisa' => 100]);
        $product->increment('stok', 100);
    }

    public function test_sale_uses_database_price_and_stays_pending_without_changing_stock(): void
    {
        $product = Produk::where('kode_produk', 'PRD-0001')->firstOrFail();
        $before = $product->stok;
        $sale = $this->asKasir()->postJson('/api/v1/sales', [
            'metode_pembayaran' => 'tunai',
            'details' => [
                ['id_produk' => $product->id_produk, 'jumlah' => 2],
                ['id_produk' => $product->id_produk, 'jumlah' => 1],
            ],
        ])->assertCreated()->json('data');

        $this->assertMatchesRegularExpression('/^SLS-\d{8}-\d{4}$/', $sale['kode_penjualan']);
        $this->assertSame('pending', $sale['status_pembayaran']);
        $this->assertSame(3, $sale['details'][0]['jumlah']);
        $this->assertSame(number_format((float) $product->harga * 3, 2, '.', ''), $sale['details'][0]['subtotal']);
        $this->assertSame($before, $product->fresh()->stok);
        $this->assertNull($sale['details'][0]['hpp_satuan']);
    }

    public function test_rfid_card_product_sale_uses_product_sales_fifo_and_does_not_create_membership(): void
    {
        $product = Produk::where('kode_produk', 'PRD-0001')->firstOrFail();
        $product->update(['nama_produk' => 'Kartu RFID', 'harga' => 10000]);
        $membershipsBefore = Membership::count();
        $cardsBefore = RfidCard::count();
        $beforeStock = $product->fresh()->stok;
        DetailPembelianStok::where('id_produk', $product->id_produk)->update(['harga_beli_satuan' => 1500]);

        $sale = $this->createSale('tunai', $product, 1);
        $this->assertSame('10000.00', $sale['total_harga']);
        $this->asKasir()->postJson('/api/v1/sales/'.$sale['id_penjualan'].'/confirm')->assertOk();

        $detail = DetailPenjualan::where('id_penjualan', $sale['id_penjualan'])->firstOrFail();
        $this->assertSame('1500.00', $detail->getRawOriginal('hpp_satuan'));
        $this->assertSame($beforeStock - 1, $product->fresh()->stok);
        $this->assertSame($membershipsBefore, Membership::count());
        $this->assertSame($cardsBefore, RfidCard::count());
    }

    public function test_pending_sale_created_while_active_can_confirm_after_product_is_deactivated(): void
    {
        $product = Produk::where('kode_produk', 'PRD-0001')->firstOrFail();
        $sale = $this->createSale('tunai', $product, 1);
        $product->update(['status_produk' => 'nonaktif']);
        $this->asKasir()->postJson('/api/v1/sales/'.$sale['id_penjualan'].'/confirm')
            ->assertOk()->assertJsonPath('data.status_pembayaran', 'berhasil');
    }

    public function test_client_cannot_submit_total_harga(): void
    {
        $product = Produk::where('kode_produk', 'PRD-0001')->firstOrFail();

        $this->asKasir()->postJson('/api/v1/sales', [
            'metode_pembayaran' => 'tunai',
            'total_harga' => 1,
            'details' => [[
                'id_produk' => $product->id_produk,
                'jumlah' => 1,
            ]],
        ])->assertUnprocessable();
    }

    public function test_client_cannot_submit_diskon(): void
    {
        $product = Produk::where('kode_produk', 'PRD-0001')->firstOrFail();

        $this->asKasir()->postJson('/api/v1/sales', [
            'metode_pembayaran' => 'tunai',
            'diskon' => 999999,
            'details' => [[
                'id_produk' => $product->id_produk,
                'jumlah' => 1,
            ]],
        ])->assertUnprocessable();
    }

    public function test_client_cannot_submit_harga_jual_satuan(): void
    {
        $this->assertManipulatedDetailFieldRejected('harga_jual_satuan', 1);
    }

    public function test_client_cannot_submit_subtotal(): void
    {
        $this->assertManipulatedDetailFieldRejected('subtotal', 1);
    }

    public function test_client_cannot_submit_hpp_satuan(): void
    {
        $this->assertManipulatedDetailFieldRejected('hpp_satuan', 0);
    }

    public function test_qris_requires_proof_and_tunai_can_confirm(): void
    {
        $this->fakeStorage('local');
        $product = Produk::where('kode_produk', 'PRD-0001')->firstOrFail();
        $qris = $this->createSale('qris', $product, 1);
        $this->asKasir()->postJson('/api/v1/sales/'.$qris['id_penjualan'].'/confirm')->assertConflict();
        $this->assertSame('pending', Penjualan::findOrFail($qris['id_penjualan'])->status_pembayaran);

        $this->asKasir()->post('/api/v1/sales/'.$qris['id_penjualan'].'/proof', [
            'bukti_pembayaran' => UploadedFile::fake()->image('proof.png'),
        ])->assertOk()->assertJsonPath('data.bukti_pembayaran', true);
        $this->asKasir()->postJson('/api/v1/sales/'.$qris['id_penjualan'].'/confirm')->assertOk()->assertJsonPath('data.status_pembayaran', 'berhasil');
        $this->asKasir()->postJson('/api/v1/sales/'.$qris['id_penjualan'].'/cancel')->assertConflict();

        $cash = $this->createSale('tunai', $product, 1);
        $this->asKasir()->postJson('/api/v1/sales/'.$cash['id_penjualan'].'/confirm')->assertOk()->assertJsonPath('data.status_pembayaran', 'berhasil');
    }

    public function test_successful_sale_records_wib_timestamp_once(): void
    {
        $product = Produk::where('kode_produk', 'PRD-0001')->firstOrFail();
        $sale = $this->createSale('tunai', $product, 1);
        $expected = CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s');

        $response = $this->asKasir()->postJson('/api/v1/sales/'.$sale['id_penjualan'].'/confirm')->assertOk();

        $stored = Penjualan::findOrFail($sale['id_penjualan']);
        $this->assertSame('berhasil', $stored->status_pembayaran);
        $this->assertSame($expected, $stored->getRawOriginal('waktu_pembayaran_berhasil'));
        $this->assertSame($expected, $stored->fresh()->getRawOriginal('waktu_pembayaran_berhasil'));
        $this->assertSame(
            CarbonImmutable::createFromFormat('Y-m-d H:i:s', $expected, 'Asia/Jakarta')->toISOString(true),
            $response->json('data.waktu_pembayaran_berhasil'),
        );
        $this->assertStringEndsWith('+07:00', $response->json('data.waktu_pembayaran_berhasil'));
    }

    public function test_successful_sale_records_hpp_snapshot_and_does_not_change_when_product_price_changes(): void
    {
        $product = Produk::where('kode_produk', 'PRD-0001')->firstOrFail();
        $sale = $this->createSale('tunai', $product, 1);

        $this->asKasir()->postJson('/api/v1/sales/'.$sale['id_penjualan'].'/confirm')->assertOk();

        $detail = DetailPenjualan::where('id_penjualan', $sale['id_penjualan'])->firstOrFail();
        $hpp = $detail->getRawOriginal('hpp_satuan');
        $this->assertNotNull($hpp);
        $this->assertGreaterThanOrEqual(0, (float) $hpp);

        $product->update(['harga' => 999999.99]);
        DetailPembelianStok::where('id_produk', $product->id_produk)->update(['harga_beli_satuan' => 888888.88]);
        DetailPembelianStok::where('id_produk', $product->id_produk)->update(['harga_beli_satuan' => 777777.77]);

        $this->assertSame($hpp, $detail->fresh()->getRawOriginal('hpp_satuan'));
    }

    public function test_failed_sale_confirmation_rolls_back_status_and_timestamp(): void
    {
        $product = Produk::where('kode_produk', 'PRD-0001')->firstOrFail();
        $beforeStock = $product->stok;
        $sale = $this->createSale('tunai', $product, 1);
        Event::listen('eloquent.updated: '.Penjualan::class, static function (): void {
            throw new \RuntimeException('simulated sale confirmation failure');
        });

        try {
            $this->asKasir()->postJson('/api/v1/sales/'.$sale['id_penjualan'].'/confirm')->assertServerError();
        } finally {
            Event::forget('eloquent.updated: '.Penjualan::class);
        }

        $stored = Penjualan::findOrFail($sale['id_penjualan']);
        $this->assertSame('pending', $stored->status_pembayaran);
        $this->assertNull($stored->waktu_pembayaran_berhasil);
        $this->assertSame($beforeStock, $product->fresh()->stok);
        $this->assertNull(DetailPenjualan::where('id_penjualan', $sale['id_penjualan'])->value('hpp_satuan'));
    }

    public function test_insufficient_stock_rolls_back_all_fifo_changes_and_keeps_sale_pending(): void
    {
        $product = Produk::where('kode_produk', 'PRD-0001')->firstOrFail();
        $before = $product->fresh()->stok;
        $sale = $this->createSale('tunai', $product, $before + 1);

        $this->asKasir()->postJson('/api/v1/sales/'.$sale['id_penjualan'].'/confirm')->assertConflict();
        $this->assertSame('pending', Penjualan::findOrFail($sale['id_penjualan'])->status_pembayaran);
        $this->assertSame($before, $product->fresh()->stok);
        $this->assertNull(DetailPenjualan::where('id_penjualan', $sale['id_penjualan'])->value('hpp_satuan'));
    }

    public function test_sales_require_kasir_and_authentication(): void
    {
        $this->getJson('/api/v1/sales')->assertUnauthorized();
        $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum')->getJson('/api/v1/sales')->assertForbidden();
    }

    public function test_sales_index_search_matches_full_partial_and_literal_wildcards(): void
    {
        $product = Produk::where('kode_produk', 'PRD-0001')->firstOrFail();
        $first = Penjualan::create([
            'id_pengguna' => Pengguna::where('username', 'kasir1')->firstOrFail()->id_pengguna,
            'kode_penjualan' => 'SLS-SEARCH-ALPHA',
            'tanggal_penjualan' => now(), 'total_harga' => 100,
            'metode_pembayaran' => 'tunai', 'status_pembayaran' => 'pending',
        ]);
        Penjualan::create([
            'id_pengguna' => Pengguna::where('username', 'kasir1')->firstOrFail()->id_pengguna,
            'kode_penjualan' => 'SLS-SEARCH-BETA',
            'tanggal_penjualan' => now(), 'total_harga' => 100,
            'metode_pembayaran' => 'qris', 'status_pembayaran' => 'berhasil',
        ]);

        $this->asKasir()->getJson('/api/v1/sales?search=SLS-SEARCH-ALPHA')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kode_penjualan', $first->kode_penjualan);
        $this->asKasir()->getJson('/api/v1/sales?search=SEARCH')
            ->assertOk()->assertJsonCount(2, 'data');
        $this->asKasir()->getJson('/api/v1/sales?search=%')
            ->assertOk()->assertJsonCount(0, 'data');
        $this->asKasir()->getJson('/api/v1/sales?search=SEARCH&status_pembayaran=berhasil&metode_pembayaran=qris')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kode_penjualan', 'SLS-SEARCH-BETA');
        $this->asKasir()->getJson('/api/v1/sales?search=SEARCH&per_page=1&page=2')
            ->assertOk()->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.total', 2);
    }

    public function test_sales_search_is_validated(): void
    {
        $this->asKasir()->getJson('/api/v1/sales?search[]=invalid')->assertUnprocessable();
        $this->asKasir()->getJson('/api/v1/sales?search='.str_repeat('x', 101))->assertUnprocessable();
    }

    public function test_cancelled_sale_rejects_confirmation_and_proof_without_changing_status(): void
    {
        $this->fakeStorage('local');
        $sale = $this->createSale('qris', Produk::where('kode_produk', 'PRD-0001')->firstOrFail(), 1);
        $this->asKasir()->postJson('/api/v1/sales/'.$sale['id_penjualan'].'/cancel')->assertOk();

        $this->asKasir()->postJson('/api/v1/sales/'.$sale['id_penjualan'].'/confirm')->assertConflict();
        $this->asKasir()->post('/api/v1/sales/'.$sale['id_penjualan'].'/proof', [
            'bukti_pembayaran' => UploadedFile::fake()->image('late-proof.png'),
        ])->assertConflict();
        $this->assertSame('dibatalkan', Penjualan::findOrFail($sale['id_penjualan'])->status_pembayaran);
    }

    public function test_successful_sale_rejects_confirmation_and_proof_without_changing_status(): void
    {
        $this->fakeStorage('local');
        $product = Produk::where('kode_produk', 'PRD-0001')->firstOrFail();
        $sale = $this->createSale('qris', $product, 1);
        $this->asKasir()->post('/api/v1/sales/'.$sale['id_penjualan'].'/proof', [
            'bukti_pembayaran' => UploadedFile::fake()->image('proof-terminal.png'),
        ])->assertOk();
        $this->asKasir()->postJson('/api/v1/sales/'.$sale['id_penjualan'].'/confirm')->assertOk();

        $this->asKasir()->postJson('/api/v1/sales/'.$sale['id_penjualan'].'/confirm')->assertConflict();
        $this->asKasir()->post('/api/v1/sales/'.$sale['id_penjualan'].'/proof', [
            'bukti_pembayaran' => UploadedFile::fake()->image('replacement.png'),
        ])->assertConflict();
        $this->assertSame('berhasil', Penjualan::findOrFail($sale['id_penjualan'])->status_pembayaran);
    }

    private function createSale(string $method, Produk $product, int $quantity): array
    {
        return $this->asKasir()->postJson('/api/v1/sales', [
            'metode_pembayaran' => $method,
            'details' => [['id_produk' => $product->id_produk, 'jumlah' => $quantity]],
        ])->assertCreated()->json('data');
    }

    private function assertManipulatedDetailFieldRejected(string $field, int|float $value): void
    {
        $product = Produk::where('kode_produk', 'PRD-0001')->firstOrFail();

        $this->asKasir()->postJson('/api/v1/sales', [
            'metode_pembayaran' => 'tunai',
            'details' => [[
                'id_produk' => $product->id_produk,
                'jumlah' => 1,
                $field => $value,
            ]],
        ])->assertUnprocessable();
    }

    private function asKasir(): self
    {
        return $this->actingAs(Pengguna::where('username', 'kasir1')->firstOrFail(), 'sanctum');
    }
}
