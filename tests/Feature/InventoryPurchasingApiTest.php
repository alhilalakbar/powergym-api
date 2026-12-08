<?php

namespace Tests\Feature;

use App\Models\DetailPembelianStok;
use App\Models\DetailPenerimaanPembelian;
use App\Models\DetailPermintaanPembelian;
use App\Models\PembelianStok;
use App\Models\PenerimaanPembelian;
use App\Models\Pengguna;
use App\Models\PermintaanPembelian;
use App\Models\Produk;
use App\Models\SupplierProduk;
use App\Services\InventoryPurchasingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InventoryPurchasingApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $roles = DB::table('role')->pluck('id_role', 'nama_role');
        foreach ([['admin1', 'Admin'], ['owner', 'Owner'], ['kasir1', 'Kasir']] as [$username, $role]) {
            Pengguna::firstOrCreate(
                ['username' => $username],
                ['id_role' => $roles[$role], 'password' => Hash::make('password'), 'nama_lengkap' => ucfirst($role).' Test', 'email' => null],
            );
        }

        $categoryId = DB::table('kategori_produk')->value('id_kategori_produk');
        foreach (['PRD-001', 'PRD-020'] as $code) {
            Produk::firstOrCreate(
                ['kode_produk' => $code],
                ['id_kategori_produk' => $categoryId, 'nama_produk' => 'Test '.$code, 'harga' => 1000, 'stok' => 0, 'stok_minimum' => 0, 'stok_maksimum' => 100, 'status_produk' => 'aktif'],
            );
        }
        SupplierProduk::firstOrCreate(['kode_supplier_produk' => 'SUP-TEST'], ['nama_supplier' => 'Supplier Test', 'status_supplier' => 'aktif']);
    }

    public function test_purchase_request_documents_authorize_roles_ownership_and_status(): void
    {
        $admin = Pengguna::where('username', 'admin1')->firstOrFail();
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();
        $otherAdmin = Pengguna::create([
            'id_role' => DB::table('role')->where('nama_role', 'Admin')->value('id_role'),
            'username' => 'document-other-'.uniqid(),
            'password' => Hash::make('password'),
            'nama_lengkap' => 'Admin Lain',
        ]);
        $request = PermintaanPembelian::create([
            'id_pengaju' => $admin->id_pengguna,
            'kode_permintaan' => 'DOC-API-'.uniqid(),
            'tanggal_permintaan' => now('Asia/Jakarta'),
            'status_permintaan' => 'pending',
            'alasan' => 'Audit dokumen',
        ]);
        DetailPermintaanPembelian::create([
            'id_permintaan' => $request->id_permintaan,
            'id_produk' => Produk::where('kode_produk', 'PRD-001')->firstOrFail()->id_produk,
            'jumlah_diminta' => 2,
        ]);
        $path = '/api/v1/permintaan-pembelian/'.$request->id_permintaan.'/documents/';

        $this->getJson($path.'request')->assertUnauthorized();
        $ownerRequest = $this->actingAs($owner, 'sanctum')->get($path.'request');
        $ownerRequest->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition');
        $this->assertStringStartsWith('%PDF-', $ownerRequest->getContent());
        $this->actingAs($admin, 'sanctum')->get($path.'request')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($otherAdmin, 'sanctum')->get($path.'request')->assertForbidden();
        $this->actingAs($kasir, 'sanctum')->get($path.'request')->assertForbidden();
        $this->actingAs($owner, 'sanctum')->get($path.'approval')->assertConflict();

        $request->update([
            'status_permintaan' => 'disetujui',
            'id_penyetuju' => $owner->id_pengguna,
            'tanggal_persetujuan' => now('Asia/Jakarta'),
        ]);
        $approval = $this->actingAs($owner, 'sanctum')->get($path.'approval');
        $approval->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition');
        $this->assertStringStartsWith('%PDF-', $approval->getContent());
    }

    public function test_admin_creates_owner_approves_and_admin_purchases_from_request(): void
    {
        $product = Produk::where('kode_produk', 'PRD-020')->firstOrFail();
        $supplier = SupplierProduk::firstOrFail();
        $created = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['alasan' => 'Test request', 'catatan' => 'Catatan Admin', 'details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 4]]])->assertCreated()->json('data');
        $this->assertSame('pending', $created['status_permintaan']);
        $this->assertSame('Catatan Admin', $created['catatan']);
        $this->assertNull($created['catatan_persetujuan']);
        $this->asAdmin()->postJson('/api/v1/permintaan-pembelian/'.$created['id_permintaan'].'/keputusan', ['status' => 'disetujui', 'details' => [['id_detail_permintaan' => $created['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => $created['details'][0]['jumlah_diminta']]]])->assertForbidden();
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$created['id_permintaan'].'/keputusan', ['status' => 'disetujui', 'catatan' => 'Catatan Owner', 'details' => [['id_detail_permintaan' => $created['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => $created['details'][0]['jumlah_diminta']]]])->assertOk()->assertJsonPath('data.status_permintaan', 'disetujui')->assertJsonPath('data.catatan', 'Catatan Admin')->assertJsonPath('data.catatan_persetujuan', 'Catatan Owner');
        $stored = PermintaanPembelian::findOrFail($created['id_permintaan']);
        $this->assertSame('Catatan Admin', $stored->catatan);
        $this->assertSame('Catatan Owner', $stored->catatan_persetujuan);
        $purchase = $this->asAdmin()->postJson('/api/v1/pembelian-stok', ['id_permintaan' => $created['id_permintaan'], 'id_supplier_produk' => $supplier->id_supplier_produk, 'metode_pembayaran' => 'transfer', 'details' => [['id_produk' => $product->id_produk, 'jumlah' => 4, 'harga_beli_satuan' => 1200]]])->assertCreated()->json('data');
        $this->assertSame('4800.00', $purchase['total_harga']);
        $this->assertSame('belum_diterima', $purchase['status_penerimaan']);
        $this->assertMatchesRegularExpression('/^PUR-\d{8}-\d{4}$/', $purchase['kode_pembelian']);
    }

    public function test_existing_request_without_approval_note_remains_readable(): void
    {
        $product = Produk::where('kode_produk', 'PRD-020')->firstOrFail();
        $request = PermintaanPembelian::create([
            'id_pengaju' => Pengguna::where('username', 'admin1')->value('id_pengguna'),
            'kode_permintaan' => 'LEGACY-'.uniqid(),
            'tanggal_permintaan' => now('Asia/Jakarta'),
            'status_permintaan' => 'pending',
            'catatan' => 'Catatan legacy',
        ]);
        DetailPermintaanPembelian::create([
            'id_permintaan' => $request->id_permintaan,
            'id_produk' => $product->id_produk,
            'jumlah_diminta' => 2,
        ]);

        $this->asAdmin()
            ->getJson('/api/v1/permintaan-pembelian/'.$request->id_permintaan)
            ->assertOk()
            ->assertJsonPath('data.catatan', 'Catatan legacy')
            ->assertJsonPath('data.catatan_persetujuan', null);
    }

    public function test_purchase_request_search_pagination_and_quota_metadata_are_consistent(): void
    {
        $product = Produk::where('kode_produk', 'PRD-020')->firstOrFail();
        $request = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', [
            'alasan' => 'Searchable quota request',
            'details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 5]],
        ])->assertCreated()->json('data');
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', [
            'status' => 'disetujui',
            'details' => [['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => 5]],
        ])->assertOk();

        $search = $this->asAdmin()->getJson('/api/v1/permintaan-pembelian?search='.urlencode($request['kode_permintaan']).'&status_permintaan=disetujui&per_page=1')
            ->assertOk()->assertJsonPath('meta.current_page', 1);
        $search->assertJsonFragment(['id_permintaan' => $request['id_permintaan']]);
        $search->assertJsonPath('data.0.details.0.jumlah_disetujui', 5);
        $search->assertJsonPath('data.0.details.0.jumlah_sudah_dipesan', 0);
        $search->assertJsonPath('data.0.details.0.jumlah_tersisa', 5);

        $this->asAdmin()->getJson('/api/v1/permintaan-pembelian?search='.urlencode('Searchable quota request'))->assertOk()->assertJsonFragment(['id_permintaan' => $request['id_permintaan']]);
        $this->asAdmin()->getJson('/api/v1/permintaan-pembelian?search='.urlencode($product->nama_produk))->assertOk()->assertJsonFragment(['id_permintaan' => $request['id_permintaan']]);
        $this->asOwner()->getJson('/api/v1/permintaan-pembelian?search='.urlencode(Pengguna::where('username', 'admin1')->value('nama_lengkap')))->assertOk()->assertJsonFragment(['id_permintaan' => $request['id_permintaan']]);

        $detail = $this->asAdmin()->getJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'])
            ->assertOk();
        $detail->assertJsonPath('data.details.0.jumlah_sudah_dipesan', 0);
        $detail->assertJsonPath('data.details.0.jumlah_tersisa', 5);

        $supplier = SupplierProduk::firstOrFail();
        $purchase = $this->asAdmin()->postJson('/api/v1/pembelian-stok', [
            'id_permintaan' => $request['id_permintaan'],
            'id_supplier_produk' => $supplier->id_supplier_produk,
            'metode_pembayaran' => 'tunai',
            'details' => [['id_produk' => $product->id_produk, 'jumlah' => 3, 'harga_beli_satuan' => 1000]],
        ])->assertCreated()->json('data');

        $draftAvailable = $this->asAdmin()->getJson('/api/v1/permintaan-pembelian?tersedia_untuk_pembelian=1&search='.urlencode($request['alasan']))
            ->assertOk();
        $draftAvailable->assertJsonFragment(['id_permintaan' => $request['id_permintaan']]);
        $draftAvailable->assertJsonPath('data.0.details.0.jumlah_sudah_dipesan', 0);
        $draftAvailable->assertJsonPath('data.0.details.0.jumlah_tersisa', 5);

        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/confirm')->assertOk();
        $partial = $this->asAdmin()->getJson('/api/v1/permintaan-pembelian?tersedia_untuk_pembelian=1&search='.urlencode($request['kode_permintaan']))
            ->assertOk();
        $partial->assertJsonFragment(['id_permintaan' => $request['id_permintaan']]);
        $partial->assertJsonPath('data.0.details.0.jumlah_sudah_dipesan', 3);
        $partial->assertJsonPath('data.0.details.0.jumlah_tersisa', 2);

        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/cancel', ['alasan_pembatalan' => 'Testing quota release'])->assertOk();
        $released = $this->asAdmin()->getJson('/api/v1/permintaan-pembelian?tersedia_untuk_pembelian=1&search='.urlencode($request['kode_permintaan']))
            ->assertOk();
        $released->assertJsonPath('data.0.details.0.jumlah_sudah_dipesan', 0);
        $released->assertJsonPath('data.0.details.0.jumlah_tersisa', 5);
    }

    public function test_stock_purchase_and_receiving_search_are_server_side_and_preserve_filters(): void
    {
        $product = Produk::where('kode_produk', 'PRD-020')->firstOrFail();
        $supplier = SupplierProduk::firstOrFail();
        $request = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', [
            'alasan' => 'Search purchase request',
            'details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 2]],
        ])->assertCreated()->json('data');
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', [
            'status' => 'disetujui',
            'details' => [['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => 2]],
        ])->assertOk();
        $purchase = $this->asAdmin()->postJson('/api/v1/pembelian-stok', [
            'id_permintaan' => $request['id_permintaan'],
            'id_supplier_produk' => $supplier->id_supplier_produk,
            'metode_pembayaran' => 'tunai',
            'details' => [['id_produk' => $product->id_produk, 'jumlah' => 2, 'harga_beli_satuan' => 100]],
        ])->assertCreated()->json('data');

        $this->asAdmin()->getJson('/api/v1/pembelian-stok?search='.urlencode($purchase['kode_pembelian']).'&lifecycle=berjalan&status_pembayaran=belum_lunas')
            ->assertOk()->assertJsonFragment(['id_pembelian_stok' => $purchase['id_pembelian_stok']]);
        $this->asAdmin()->getJson('/api/v1/pembelian-stok?search='.urlencode(substr($purchase['kode_pembelian'], -4)).'&per_page=1&page=1')
            ->assertOk()->assertJsonPath('meta.current_page', 1)->assertJsonPath('meta.total', 1);
        $this->asAdmin()->getJson('/api/v1/pembelian-stok?search=%')->assertOk()->assertJsonCount(0, 'data');

        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/confirm')->assertOk();
        $receipt = $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/penerimaan', [
            'details' => [['id_detail_pembelian_stok' => $purchase['details'][0]['id_detail_pembelian_stok'], 'jumlah' => 1]],
        ])->assertCreated()->json('data');
        $this->asAdmin()->getJson('/api/v1/penerimaan-pembelian?search='.urlencode($receipt['kode_penerimaan']))
            ->assertOk()->assertJsonFragment(['id_penerimaan' => $receipt['id_penerimaan']]);
        $this->asAdmin()->getJson('/api/v1/penerimaan-pembelian?search=_')->assertOk()->assertJsonCount(0, 'data');
        $this->asOwner()->getJson('/api/v1/penerimaan-pembelian')->assertOk();
    }

    public function test_owner_and_admin_can_list_receipts_with_receiver_and_kasir_cannot(): void
    {
        $product = Produk::where('kode_produk', 'PRD-020')->firstOrFail();
        $supplier = SupplierProduk::firstOrFail();
        $request = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 1]]])->assertCreated()->json('data');
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', ['status' => 'disetujui', 'details' => [['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => 1]]])->assertOk();
        $purchase = $this->asAdmin()->postJson('/api/v1/pembelian-stok', ['id_permintaan' => $request['id_permintaan'], 'id_supplier_produk' => $supplier->id_supplier_produk, 'metode_pembayaran' => 'tunai', 'details' => [['id_produk' => $product->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 100]]])->assertCreated()->json('data');
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/confirm')->assertOk();
        $receipt = $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/penerimaan', ['details' => [['id_detail_pembelian_stok' => $purchase['details'][0]['id_detail_pembelian_stok'], 'jumlah' => 1]]])->assertCreated()->json('data');
        $admin = Pengguna::where('username', 'admin1')->firstOrFail();
        $this->asAdmin()->getJson('/api/v1/penerimaan-pembelian?search='.$receipt['kode_penerimaan'])->assertOk()->assertJsonPath('data.0.penerima.id_pengguna', $admin->id_pengguna)->assertJsonPath('data.0.penerima.nama_penerima', $admin->nama_lengkap);
        // The API contract grants receipt-list access to Admin only.
        $this->asOwner()->getJson('/api/v1/penerimaan-pembelian')->assertOk();
        $this->asKasir()->getJson('/api/v1/penerimaan-pembelian')->assertForbidden();
        $this->asOwner()->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/penerimaan', ['details' => [['id_detail_pembelian_stok' => $purchase['details'][0]['id_detail_pembelian_stok'], 'jumlah' => 1]]])->assertForbidden();
    }

    public function test_stock_purchase_and_receiving_search_are_validated(): void
    {
        $this->asAdmin()->getJson('/api/v1/pembelian-stok?search[]=invalid')->assertUnprocessable();
        $this->asAdmin()->getJson('/api/v1/penerimaan-pembelian?search='.str_repeat('x', 101))->assertUnprocessable();
    }

    public function test_owner_can_read_purchase_documents_but_missing_files_are_not_server_errors(): void
    {
        $product = Produk::where('kode_produk', 'PRD-001')->firstOrFail();
        $supplier = SupplierProduk::firstOrFail();
        $request = PermintaanPembelian::create([
            'id_pengaju' => Pengguna::where('username', 'admin1')->value('id_pengguna'),
            'kode_permintaan' => 'PRQ-DOC-'.uniqid(),
            'tanggal_permintaan' => now('Asia/Jakarta'),
            'alasan' => 'Fixture dokumen pembelian',
            'status_permintaan' => 'disetujui',
            'id_penyetuju' => Pengguna::where('username', 'owner')->value('id_pengguna'),
            'tanggal_persetujuan' => now('Asia/Jakarta'),
        ]);
        $detail = DetailPermintaanPembelian::create([
            'id_permintaan' => $request->id_permintaan,
            'id_produk' => $product->id_produk,
            'jumlah_diminta' => 1,
            'jumlah_disetujui' => 1,
        ]);
        $purchase = PembelianStok::create([
            'id_permintaan' => $request->id_permintaan,
            'id_supplier_produk' => $supplier->id_supplier_produk,
            'id_pengguna' => Pengguna::where('username', 'admin1')->value('id_pengguna'),
            'kode_pembelian' => 'PUR-DOC-'.uniqid(),
            'tanggal_pembelian' => now('Asia/Jakarta'),
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'belum_lunas',
            'total_harga' => 100,
            'status_penerimaan' => 'belum_diterima',
            'status_pembelian' => 'draft',
        ]);
        $this->asOwner()->get('/api/v1/pembelian-stok/'.$purchase->id_pembelian_stok.'/documents/bukti_pembayaran')->assertNotFound();
        $this->asOwner()->get('/api/v1/pembelian-stok/'.$purchase->id_pembelian_stok.'/documents/bukti_nota')->assertNotFound();
        $this->asOwner()->postJson('/api/v1/pembelian-stok/'.$purchase->id_pembelian_stok.'/pay')->assertForbidden();
    }

    public function test_fully_realized_request_is_excluded_and_products_are_aggregated_separately(): void
    {
        $products = Produk::whereIn('kode_produk', ['PRD-001', 'PRD-020'])->get()->values();
        $request = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['details' => [
            ['id_produk' => $products[0]->id_produk, 'jumlah_diminta' => 2],
            ['id_produk' => $products[1]->id_produk, 'jumlah_diminta' => 4],
        ]])->assertCreated()->json('data');
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', ['status' => 'disetujui', 'details' => [
            ['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => 2],
            ['id_detail_permintaan' => $request['details'][1]['id_detail_permintaan'], 'jumlah_disetujui' => 4],
        ]])->assertOk();
        $supplier = SupplierProduk::firstOrFail();
        $purchase = $this->asAdmin()->postJson('/api/v1/pembelian-stok', [
            'id_permintaan' => $request['id_permintaan'],
            'id_supplier_produk' => $supplier->id_supplier_produk,
            'metode_pembayaran' => 'tunai',
            'details' => [['id_produk' => $products[0]->id_produk, 'jumlah' => 2, 'harga_beli_satuan' => 1000]],
        ])->assertCreated()->json('data');
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/confirm')->assertOk();

        $available = $this->asAdmin()->getJson('/api/v1/permintaan-pembelian?tersedia_untuk_pembelian=1&search='.urlencode($request['kode_permintaan']))->assertOk();
        $available->assertJsonFragment(['id_permintaan' => $request['id_permintaan']]);
        $available->assertJsonPath('data.0.details.0.jumlah_tersisa', 0);
        $available->assertJsonPath('data.0.details.1.jumlah_tersisa', 4);

        $second = $this->asAdmin()->postJson('/api/v1/pembelian-stok', [
            'id_permintaan' => $request['id_permintaan'],
            'id_supplier_produk' => $supplier->id_supplier_produk,
            'metode_pembayaran' => 'tunai',
            'details' => [['id_produk' => $products[1]->id_produk, 'jumlah' => 4, 'harga_beli_satuan' => 1000]],
        ])->assertCreated()->json('data');
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$second['id_pembelian_stok'].'/confirm')->assertOk();
        $this->asAdmin()->getJson('/api/v1/permintaan-pembelian?tersedia_untuk_pembelian=1&search='.urlencode($request['kode_permintaan']))
            ->assertOk()->assertJsonPath('data', []);
    }

    public function test_search_pagination_applies_after_filter_without_duplicate_requests_from_product_details(): void
    {
        $product = Produk::where('kode_produk', 'PRD-020')->firstOrFail();
        $ids = [];
        foreach (['pagination one', 'pagination two'] as $reason) {
            $created = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', [
                'alasan' => $reason,
                'details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 2]],
            ])->assertCreated()->json('data');
            $ids[] = $created['id_permintaan'];
        }

        $first = $this->asAdmin()->getJson('/api/v1/permintaan-pembelian?search=pagination&per_page=1&page=1')
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('meta.last_page', 2);
        $second = $this->asAdmin()->getJson('/api/v1/permintaan-pembelian?search=pagination&per_page=1&page=2')
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('meta.last_page', 2);

        $firstId = $first->json('data.0.id_permintaan');
        $secondId = $second->json('data.0.id_permintaan');
        $this->assertContains($firstId, $ids);
        $this->assertContains($secondId, $ids);
        $this->assertNotSame($firstId, $secondId);
    }

    public function test_purchase_lifecycle_filters_preserve_receipt_and_payment_semantics(): void
    {
        $product = Produk::where('kode_produk', 'PRD-020')->firstOrFail();
        $supplier = SupplierProduk::firstOrFail();
        $request = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 5]]])->assertCreated()->json('data');
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', ['status' => 'disetujui', 'details' => [['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => 5]]])->assertOk();
        // An approved request with unused quota is still in the running lifecycle.
        $this->asAdmin()->getJson('/api/v1/permintaan-pembelian?lifecycle=berjalan&search='.urlencode($request['kode_permintaan']))->assertOk()->assertJsonFragment(['id_permintaan' => $request['id_permintaan']]);
        $this->asAdmin()->getJson('/api/v1/permintaan-pembelian?lifecycle=riwayat&search='.urlencode($request['kode_permintaan']))->assertOk()->assertJsonMissing(['id_permintaan' => $request['id_permintaan']]);
        $draft = $this->asAdmin()->postJson('/api/v1/pembelian-stok', ['id_permintaan' => $request['id_permintaan'], 'id_supplier_produk' => $supplier->id_supplier_produk, 'metode_pembayaran' => 'tunai', 'details' => [['id_produk' => $product->id_produk, 'jumlah' => 2, 'harga_beli_satuan' => 1000]]])->assertCreated()->json('data');
        $this->asAdmin()->getJson('/api/v1/pembelian-stok?lifecycle=berjalan&status_pembayaran=lunas')->assertOk()->assertJsonMissing(['id_pembelian_stok' => $draft['id_pembelian_stok']]);
        $this->asAdmin()->getJson('/api/v1/pembelian-stok?lifecycle=berjalan')->assertOk()->assertJsonFragment(['id_pembelian_stok' => $draft['id_pembelian_stok']]);
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$draft['id_pembelian_stok'].'/confirm')->assertOk();
        $this->asAdmin()->getJson('/api/v1/pembelian-stok?lifecycle=berjalan&status_pembayaran=belum_lunas')->assertOk()->assertJsonFragment(['id_pembelian_stok' => $draft['id_pembelian_stok']]);
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$draft['id_pembelian_stok'].'/pay')->assertOk();
        $this->asAdmin()->getJson('/api/v1/pembelian-stok?lifecycle=berjalan&status_pembayaran=lunas')->assertOk()->assertJsonFragment(['id_pembelian_stok' => $draft['id_pembelian_stok']]);
        $this->asAdmin()->getJson('/api/v1/pembelian-stok?lifecycle=riwayat&status_pembayaran=lunas')->assertOk()->assertJsonMissing(['id_pembelian_stok' => $draft['id_pembelian_stok']]);
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$draft['id_pembelian_stok'].'/penerimaan', ['details' => [['id_detail_pembelian_stok' => $draft['details'][0]['id_detail_pembelian_stok'], 'jumlah' => 2]]])->assertCreated();
        $this->asAdmin()->getJson('/api/v1/pembelian-stok?lifecycle=riwayat&status_pembayaran=lunas')->assertOk()->assertJsonFragment(['id_pembelian_stok' => $draft['id_pembelian_stok']]);
        $this->asAdmin()->getJson('/api/v1/pembelian-stok?lifecycle=invalid')->assertUnprocessable();
    }

    public function test_purchase_request_lifecycle_filters_pending_available_exhausted_and_rejected(): void
    {
        $product = Produk::where('kode_produk', 'PRD-020')->firstOrFail();
        $supplier = SupplierProduk::firstOrFail();
        $pending = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['alasan' => 'Lifecycle pending', 'details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 2]]])->assertCreated()->json('data');
        $approved = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['alasan' => 'Lifecycle approved', 'details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 2]]])->assertCreated()->json('data');
        $rejected = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['alasan' => 'Lifecycle rejected', 'details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 2]]])->assertCreated()->json('data');
        foreach ([$approved, $rejected] as $request) {
            $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', ['status' => $request['id_permintaan'] === $approved['id_permintaan'] ? 'disetujui' : 'ditolak', 'details' => [['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => $request['id_permintaan'] === $approved['id_permintaan'] ? 2 : 0]]])->assertOk();
        }
        $purchase = $this->asAdmin()->postJson('/api/v1/pembelian-stok', ['id_permintaan' => $approved['id_permintaan'], 'id_supplier_produk' => $supplier->id_supplier_produk, 'metode_pembayaran' => 'tunai', 'details' => [['id_produk' => $product->id_produk, 'jumlah' => 2, 'harga_beli_satuan' => 1000]]])->assertCreated()->json('data');
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/confirm')->assertOk();

        $running = $this->asAdmin()->getJson('/api/v1/permintaan-pembelian?lifecycle=berjalan&search=Lifecycle')->assertOk();
        $runningIds = collect($running->json('data'))->pluck('id_permintaan')->all();
        $this->assertContains($pending['id_permintaan'], $runningIds);

        $history = $this->asAdmin()->getJson('/api/v1/permintaan-pembelian?lifecycle=riwayat&search=Lifecycle')->assertOk();
        $historyIds = collect($history->json('data'))->pluck('id_permintaan')->all();
        $this->assertContains($approved['id_permintaan'], $historyIds);
        $this->assertContains($rejected['id_permintaan'], $historyIds);
        $this->asAdmin()->getJson('/api/v1/permintaan-pembelian?lifecycle=invalid')->assertUnprocessable();
    }

    public function test_self_approval_and_unapproved_or_rejected_purchase_are_rejected(): void
    {
        $product = Produk::firstOrFail();
        $request = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 2]]])->assertCreated()->json('data');
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', ['status' => 'ditolak', 'details' => [['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => 0]]])->assertOk();
        $payload = ['id_permintaan' => $request['id_permintaan'], 'id_supplier_produk' => SupplierProduk::firstOrFail()->id_supplier_produk, 'metode_pembayaran' => 'tunai', 'details' => [['id_produk' => $product->id_produk, 'jumlah' => 2, 'harga_beli_satuan' => 1000]]];
        $this->asAdmin()->postJson('/api/v1/pembelian-stok', $payload)->assertConflict();
        $self = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 1]]])->assertCreated()->json('data');
        $this->assertNotSame(200, $this->asAdmin()->postJson('/api/v1/permintaan-pembelian/'.$self['id_permintaan'].'/keputusan', ['status' => 'disetujui', 'details' => [['id_detail_permintaan' => $self['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => $self['details'][0]['jumlah_diminta']]]])->status());
    }

    public function test_partial_and_full_receipts_update_stock_batches_and_status(): void
    {
        $product = Produk::where('kode_produk', 'PRD-020')->firstOrFail();
        $supplier = SupplierProduk::firstOrFail();
        $request = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 5]]])->assertCreated()->json('data');
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', ['status' => 'disetujui', 'details' => [['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => $request['details'][0]['jumlah_diminta']]]])->assertOk();
        $purchase = $this->asAdmin()->postJson('/api/v1/pembelian-stok', ['id_permintaan' => $request['id_permintaan'], 'id_supplier_produk' => $supplier->id_supplier_produk, 'metode_pembayaran' => 'tunai', 'details' => [['id_produk' => $product->id_produk, 'jumlah' => 5, 'harga_beli_satuan' => 2000]]])->assertCreated()->json('data');
        $detailId = $purchase['details'][0]['id_detail_pembelian_stok'];
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/confirm')->assertOk();
        $before = $product->fresh()->stok;
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/penerimaan', ['details' => [['id_detail_pembelian_stok' => $detailId, 'jumlah' => 2]]])->assertCreated();
        $this->assertSame($before + 2, $product->fresh()->stok);
        $this->assertSame('diterima_sebagian', PembelianStok::findOrFail($purchase['id_pembelian_stok'])->status_penerimaan);
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/penerimaan', ['details' => [['id_detail_pembelian_stok' => $detailId, 'jumlah' => 3]]])->assertCreated();
        $this->assertSame($before + 5, $product->fresh()->stok);
        $this->assertSame('selesai_diterima', PembelianStok::findOrFail($purchase['id_pembelian_stok'])->status_penerimaan);
        $this->assertSame(5, (int) DetailPenerimaanPembelian::where('id_detail_pembelian_stok', $detailId)->sum('jumlah'));
    }

    public function test_owner_can_partially_approve_multiple_details_and_purchase_only_approved_quantities(): void
    {
        $products = Produk::whereIn('kode_produk', ['PRD-001', 'PRD-020'])->get()->values();
        $request = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['details' => [
            ['id_produk' => $products[0]->id_produk, 'jumlah_diminta' => 10],
            ['id_produk' => $products[1]->id_produk, 'jumlah_diminta' => 8],
        ]])->assertCreated()->json('data');
        $decisions = [
            ['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => 4],
            ['id_detail_permintaan' => $request['details'][1]['id_detail_permintaan'], 'jumlah_disetujui' => 0],
        ];
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', ['status' => 'disetujui', 'details' => $decisions])
            ->assertOk()->assertJsonPath('data.status_permintaan', 'disetujui')
            ->assertJsonPath('data.details.0.jumlah_disetujui', 4)
            ->assertJsonPath('data.details.1.jumlah_disetujui', 0);
        $supplier = SupplierProduk::firstOrFail();
        $this->asAdmin()->postJson('/api/v1/pembelian-stok', ['id_permintaan' => $request['id_permintaan'], 'id_supplier_produk' => $supplier->id_supplier_produk, 'metode_pembayaran' => 'tunai', 'details' => [['id_produk' => $products[0]->id_produk, 'jumlah' => 4, 'harga_beli_satuan' => 1000]]])->assertCreated();
        $extra = $this->asAdmin()->postJson('/api/v1/pembelian-stok', ['id_permintaan' => $request['id_permintaan'], 'id_supplier_produk' => $supplier->id_supplier_produk, 'metode_pembayaran' => 'tunai', 'details' => [['id_produk' => $products[0]->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 1000]]])->assertCreated()->json('data');
        $first = PembelianStok::where('id_permintaan', $request['id_permintaan'])->where('status_pembelian', 'draft')->firstOrFail();
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$first->id_pembelian_stok.'/confirm')->assertOk();
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$extra['id_pembelian_stok'].'/confirm')->assertConflict();
        $this->assertSame(0, (int) DetailPembelianStok::where('id_produk', $products[1]->id_produk)->count());
    }

    public function test_only_pending_request_is_editable_and_decided_requests_are_immutable(): void
    {
        $product = Produk::firstOrFail();
        $request = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 5]]])->assertCreated()->json('data');
        $updated = $this->asAdmin()->putJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'], ['alasan' => 'Revisi pending', 'details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 7]]])->assertOk()->assertJsonPath('data.status_permintaan', 'pending')->json('data');
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', ['status' => 'disetujui', 'details' => [['id_detail_permintaan' => $updated['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => 3]]])->assertOk();
        $this->asAdmin()->putJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'], ['details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 8]]])->assertConflict();

        $rejected = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 2]]])->assertCreated()->json('data');
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$rejected['id_permintaan'].'/keputusan', ['status' => 'ditolak', 'details' => [['id_detail_permintaan' => $rejected['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => 0]]])->assertOk();
        $this->asAdmin()->putJson('/api/v1/permintaan-pembelian/'.$rejected['id_permintaan'], ['details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 4]]])->assertConflict();
    }

    public function test_inactive_product_or_invalid_decision_rolls_back_all_detail_approval(): void
    {
        $products = Produk::whereIn('kode_produk', ['PRD-001', 'PRD-020'])->get()->values();
        $request = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['details' => [['id_produk' => $products[0]->id_produk, 'jumlah_diminta' => 3], ['id_produk' => $products[1]->id_produk, 'jumlah_diminta' => 3]]])->assertCreated()->json('data');
        $products[1]->update(['status_produk' => 'nonaktif']);
        $response = $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', ['status' => 'disetujui', 'details' => [['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => 2], ['id_detail_permintaan' => $request['details'][1]['id_detail_permintaan'], 'jumlah_disetujui' => 2]]])->assertConflict();
        $this->assertNotNull($response);
        $this->assertSame(0, (int) DetailPermintaanPembelian::where('id_permintaan', $request['id_permintaan'])->whereNotNull('jumlah_disetujui')->count());
    }

    public function test_decision_requires_every_detail_and_rejects_out_of_range_quantity(): void
    {
        $products = Produk::whereIn('kode_produk', ['PRD-001', 'PRD-020'])->get()->values();
        $request = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['details' => [['id_produk' => $products[0]->id_produk, 'jumlah_diminta' => 3], ['id_produk' => $products[1]->id_produk, 'jumlah_diminta' => 3]]])->assertCreated()->json('data');
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', ['status' => 'disetujui', 'details' => [['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => 2]]])->assertConflict();
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', ['status' => 'disetujui', 'details' => [['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => 4], ['id_detail_permintaan' => $request['details'][1]['id_detail_permintaan'], 'jumlah_disetujui' => 1]]])->assertUnprocessable();
        $this->assertSame('pending', PermintaanPembelian::findOrFail($request['id_permintaan'])->status_permintaan);
        $this->assertSame(0, (int) DetailPermintaanPembelian::where('id_permintaan', $request['id_permintaan'])->whereNotNull('jumlah_disetujui')->count());
    }

    public function test_only_admin_can_create_or_edit_and_only_owner_can_decide(): void
    {
        $product = Produk::firstOrFail();
        $payload = ['details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 2]]];
        $this->asOwner()->getJson('/api/v1/permintaan-pembelian')->assertOk();
        $this->asOwner()->getJson('/api/v1/permintaan-pembelian/99999999')->assertNotFound();
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian', $payload)->assertForbidden();
        $request = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', $payload)->assertCreated()->json('data');
        $this->asOwner()->putJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'], $payload)->assertForbidden();
        $this->asAdmin()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', ['status' => 'ditolak', 'details' => [['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => 0]]])->assertForbidden();
        $this->asKasir()->getJson('/api/v1/permintaan-pembelian')->assertForbidden();
    }

    public function test_duplicate_receipt_detail_rows_are_validated_as_one_quantity(): void
    {
        $product = Produk::firstOrFail();
        $request = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 1]]])->assertCreated()->json('data');
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', ['status' => 'disetujui', 'details' => [['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => $request['details'][0]['jumlah_diminta']]]])->assertOk();
        $purchase = $this->asAdmin()->postJson('/api/v1/pembelian-stok', ['id_permintaan' => $request['id_permintaan'], 'id_supplier_produk' => SupplierProduk::firstOrFail()->id_supplier_produk, 'metode_pembayaran' => 'tunai', 'details' => [['id_produk' => $product->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 1000]]])->assertCreated()->json('data');
        $detailId = $purchase['details'][0]['id_detail_pembelian_stok'];
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/confirm')->assertOk();
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/penerimaan', ['details' => [['id_detail_pembelian_stok' => $detailId, 'jumlah' => 1], ['id_detail_pembelian_stok' => $detailId, 'jumlah' => 1]]])->assertConflict();
        $this->assertSame(0, (int) DetailPenerimaanPembelian::where('id_detail_pembelian_stok', $detailId)->sum('jumlah'));
    }

    public function test_multiple_purchases_are_bounded_by_approved_request_and_duplicate_rows_are_aggregated(): void
    {
        $product = Produk::firstOrFail();
        $supplier = SupplierProduk::firstOrFail();
        $request = $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', ['details' => [['id_produk' => $product->id_produk, 'jumlah_diminta' => 10]]])->assertCreated()->json('data');
        $this->asOwner()->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', ['status' => 'disetujui', 'details' => [['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => $request['details'][0]['jumlah_diminta']]]])->assertOk();
        $payload = fn (array $details) => ['id_permintaan' => $request['id_permintaan'], 'id_supplier_produk' => $supplier->id_supplier_produk, 'metode_pembayaran' => 'tunai', 'details' => $details];
        $detail = fn (int $quantity) => ['id_produk' => $product->id_produk, 'jumlah' => $quantity, 'harga_beli_satuan' => 1000];
        $first = $this->asAdmin()->postJson('/api/v1/pembelian-stok', $payload([$detail(7)]))->assertCreated()->json('data');
        $second = $this->asAdmin()->postJson('/api/v1/pembelian-stok', $payload([$detail(3)]))->assertCreated()->json('data');
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$first['id_pembelian_stok'].'/confirm')->assertOk();
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$second['id_pembelian_stok'].'/confirm')->assertOk();
        $third = $this->asAdmin()->postJson('/api/v1/pembelian-stok', $payload([$detail(4)]))->assertCreated()->json('data');
        $this->asAdmin()->postJson('/api/v1/pembelian-stok/'.$third['id_pembelian_stok'].'/confirm')->assertConflict();
        $this->assertSame(10, (int) PembelianStok::where('id_permintaan', $request['id_permintaan'])->where('status_pembelian', 'dipesan')->with('details')->get()->sum(fn ($purchase) => $purchase->details->sum('jumlah')));
    }

    public function test_capacity_snapshot_separates_request_draft_ordered_and_received_reservations(): void
    {
        $product = Produk::create([
            'id_kategori_produk' => DB::table('kategori_produk')->value('id_kategori_produk'),
            'kode_produk' => 'CAP-'.uniqid(),
            'nama_produk' => 'Capacity fixture',
            'harga' => 100,
            'stok' => 10,
            'stok_minimum' => 0,
            'stok_maksimum' => 100,
            'status_produk' => 'aktif',
        ]);
        $admin = Pengguna::where('username', 'admin1')->firstOrFail();
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $supplier = SupplierProduk::firstOrFail();

        $pending = PermintaanPembelian::create([
            'id_pengaju' => $admin->id_pengguna,
            'kode_permintaan' => 'CAP-P-'.uniqid(),
            'tanggal_permintaan' => now('Asia/Jakarta'),
            'status_permintaan' => 'pending',
        ]);
        DetailPermintaanPembelian::create([
            'id_permintaan' => $pending->id_permintaan,
            'id_produk' => $product->id_produk,
            'jumlah_diminta' => 8,
        ]);

        $approved = PermintaanPembelian::create([
            'id_pengaju' => $admin->id_pengguna,
            'id_penyetuju' => $owner->id_pengguna,
            'kode_permintaan' => 'CAP-A-'.uniqid(),
            'tanggal_permintaan' => now('Asia/Jakarta'),
            'tanggal_persetujuan' => now('Asia/Jakarta'),
            'status_permintaan' => 'disetujui',
        ]);
        $approvedDetail = DetailPermintaanPembelian::create([
            'id_permintaan' => $approved->id_permintaan,
            'id_produk' => $product->id_produk,
            'jumlah_diminta' => 20,
            'jumlah_disetujui' => 20,
        ]);

        $draft = PembelianStok::create([
            'id_permintaan' => $approved->id_permintaan,
            'id_supplier_produk' => $supplier->id_supplier_produk,
            'id_pengguna' => $admin->id_pengguna,
            'kode_pembelian' => 'CAP-D-'.uniqid(),
            'tanggal_pembelian' => now('Asia/Jakarta'),
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'belum_lunas',
            'total_harga' => 500,
            'status_penerimaan' => 'belum_diterima',
            'status_pembelian' => 'draft',
        ]);
        DetailPembelianStok::create([
            'id_pembelian_stok' => $draft->id_pembelian_stok,
            'id_produk' => $product->id_produk,
            'jumlah' => 5,
            'harga_beli_satuan' => 100,
            'subtotal' => 500,
        ]);

        $ordered = PembelianStok::create([
            'id_permintaan' => $approved->id_permintaan,
            'id_supplier_produk' => $supplier->id_supplier_produk,
            'id_pengguna' => $admin->id_pengguna,
            'kode_pembelian' => 'CAP-O-'.uniqid(),
            'tanggal_pembelian' => now('Asia/Jakarta'),
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'belum_lunas',
            'total_harga' => 700,
            'status_penerimaan' => 'diterima_sebagian',
            'status_pembelian' => 'dipesan',
        ]);
        $orderedDetail = DetailPembelianStok::create([
            'id_pembelian_stok' => $ordered->id_pembelian_stok,
            'id_produk' => $product->id_produk,
            'jumlah' => 7,
            'harga_beli_satuan' => 100,
            'subtotal' => 700,
        ]);
        $receipt = PenerimaanPembelian::create([
            'id_pembelian_stok' => $ordered->id_pembelian_stok,
            'id_penerima' => $admin->id_pengguna,
            'kode_penerimaan' => 'CAP-R-'.uniqid(),
            'tanggal_penerimaan' => now('Asia/Jakarta'),
        ]);
        DetailPenerimaanPembelian::create([
            'id_penerimaan' => $receipt->id_penerimaan,
            'id_detail_pembelian_stok' => $orderedDetail->id_detail_pembelian_stok,
            'jumlah' => 2,
            'qty_tersisa' => 2,
        ]);

        $snapshot = app(InventoryPurchasingService::class)->productCapacities([$product->id_produk])[$product->id_produk];

        // Pending PR: 8. Approved PR has 20 - (5 draft + 7 ordered) = 8.
        // Draft: 5. Ordered outstanding: 7 - 2 = 5. Total reserved: 26.
        $this->assertSame(26, $snapshot['stok_dipesan']);
        $this->assertSame(64, $snapshot['kapasitas_pembelian']);
        $this->assertSame(10, $snapshot['stok']);
        $this->assertSame(100, $snapshot['stok_maksimum']);
        $this->assertNotNull($approvedDetail->fresh());
    }

    public function test_simplified_stock_uses_product_quantity_and_has_no_opening_endpoint(): void
    {
        $product = Produk::where('kode_produk', 'PRD-001')->firstOrFail();
        $product->update(['stok' => 3]);
        $this->asAdmin()->getJson('/api/v1/stok-awal')->assertNotFound();
        $this->assertSame(3, (int) $product->fresh()->stok);
    }

    public function test_fifo_consumes_receipt_batches_in_date_order_with_exact_cost(): void
    {
        $product = Produk::create(['id_kategori_produk' => DB::table('kategori_produk')->value('id_kategori_produk'), 'kode_produk' => 'FIFO-'.uniqid(), 'nama_produk' => 'FIFO isolated fixture', 'harga' => 1, 'stok' => 7, 'stok_minimum' => 0, 'stok_maksimum' => 100, 'status_produk' => 'aktif']);
        $request = PermintaanPembelian::create(['id_pengaju' => Pengguna::where('username', 'admin1')->value('id_pengguna'), 'id_penyetuju' => Pengguna::where('username', 'owner')->value('id_pengguna'), 'kode_permintaan' => 'FPR-'.uniqid(), 'tanggal_permintaan' => '2026-01-01 08:00:00', 'status_permintaan' => 'disetujui', 'tanggal_persetujuan' => '2026-01-01 08:00:00']);
        $purchase = PembelianStok::create(['id_permintaan' => $request->id_permintaan, 'id_supplier_produk' => SupplierProduk::firstOrFail()->id_supplier_produk, 'id_pengguna' => $request->id_pengaju, 'kode_pembelian' => 'FPU-'.uniqid(), 'tanggal_pembelian' => '2026-02-01 08:00:00', 'metode_pembayaran' => 'tunai', 'status_pembayaran' => 'belum_lunas', 'total_harga' => 60, 'status_penerimaan' => 'selesai_diterima', 'status_pembelian' => 'dipesan']);
        $purchaseLater = PembelianStok::create(['id_permintaan' => $request->id_permintaan, 'id_supplier_produk' => SupplierProduk::firstOrFail()->id_supplier_produk, 'id_pengguna' => $request->id_pengaju, 'kode_pembelian' => 'FPU-'.uniqid(), 'tanggal_pembelian' => '2026-03-01 08:00:00', 'metode_pembayaran' => 'tunai', 'status_pembayaran' => 'belum_lunas', 'total_harga' => 120, 'status_penerimaan' => 'selesai_diterima', 'status_pembelian' => 'dipesan']);
        $detail1 = DetailPembelianStok::create(['id_pembelian_stok' => $purchase->id_pembelian_stok, 'id_produk' => $product->id_produk, 'jumlah' => 3, 'harga_beli_satuan' => 20, 'subtotal' => 60]);
        $detail2 = DetailPembelianStok::create(['id_pembelian_stok' => $purchaseLater->id_pembelian_stok, 'id_produk' => $product->id_produk, 'jumlah' => 4, 'harga_beli_satuan' => 30, 'subtotal' => 120]);
        $receipt1 = PenerimaanPembelian::create(['id_pembelian_stok' => $purchase->id_pembelian_stok, 'id_penerima' => $request->id_pengaju, 'kode_penerimaan' => 'FRC-'.uniqid(), 'tanggal_penerimaan' => '2026-02-01 08:00:00']);
        $receipt2 = PenerimaanPembelian::create(['id_pembelian_stok' => $purchaseLater->id_pembelian_stok, 'id_penerima' => $request->id_pengaju, 'kode_penerimaan' => 'FRC-'.uniqid(), 'tanggal_penerimaan' => '2026-03-01 08:00:00']);
        $batch1 = DetailPenerimaanPembelian::create(['id_penerimaan' => $receipt1->id_penerimaan, 'id_detail_pembelian_stok' => $detail1->id_detail_pembelian_stok, 'jumlah' => 3, 'qty_tersisa' => 3]);
        $batch2 = DetailPenerimaanPembelian::create(['id_penerimaan' => $receipt2->id_penerimaan, 'id_detail_pembelian_stok' => $detail2->id_detail_pembelian_stok, 'jumlah' => 4, 'qty_tersisa' => 4]);
        DB::table('produk')->where('id_produk', $product->id_produk)->update(['stok' => 7]);
        $service = app(InventoryPurchasingService::class);
        $first = $service->consume($product->id_produk, 2);
        $this->assertTrue($first['hpp_complete']);
        $this->assertSame(40.0, (float) $first['total_cost']);
        $this->assertSame(20.0, (float) $first['hpp_satuan']);
        $this->assertSame(1, $batch1->fresh()->qty_tersisa);
        $this->assertSame(4, $batch2->fresh()->qty_tersisa);
        $second = $service->consume($product->id_produk, 4);
        $this->assertSame(110.0, (float) $second['total_cost']);
        $this->assertSame(27.5, (float) $second['hpp_satuan']);
        $this->assertSame(0, $batch1->fresh()->qty_tersisa);
        $this->assertSame(1, $batch2->fresh()->qty_tersisa);
        $third = $service->consume($product->id_produk, 1);
        $this->assertSame(30.0, (float) $third['total_cost']);
        $this->assertSame(30.0, (float) $third['hpp_satuan']);
        $this->assertSame(0, $batch1->fresh()->qty_tersisa);
        $this->assertSame(0, $batch2->fresh()->qty_tersisa);
        $this->assertSame(0, (int) $product->fresh()->stok);
    }

    public function test_inventory_endpoints_require_authentication_and_role(): void
    {
        $this->getJson('/api/v1/permintaan-pembelian')->assertUnauthorized();
        $this->asKasir()->getJson('/api/v1/pembelian-stok')->assertForbidden();
        $this->asAdmin()->getJson('/api/v1/pembelian-stok/99999999')->assertNotFound();
        $this->asAdmin()->postJson('/api/v1/permintaan-pembelian', [])->assertUnprocessable();
    }

    private function asAdmin(): self
    {
        return $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum');
    }

    private function asOwner(): self
    {
        return $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum');
    }

    private function asKasir(): self
    {
        return $this->actingAs(Pengguna::where('username', 'kasir1')->firstOrFail(), 'sanctum');
    }
}
