<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\SupplierProduk;
use App\Services\InventoryPurchasingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PurchaseApiPhase3Test extends TestCase
{
    use DatabaseTransactions;

    private Produk $product;

    private SupplierProduk $supplier;

    private Pengguna $admin;

    private Pengguna $owner;

    private Pengguna $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $roles = DB::table('role')->pluck('id_role', 'nama_role');
        $makeUser = function (string $username, string $role) use ($roles): Pengguna {
            return Pengguna::firstOrCreate(['username' => $username], ['id_role' => $roles[$role], 'password' => Hash::make('password'), 'nama_lengkap' => $role.' Phase 3', 'email' => null]);
        };
        $this->admin = $makeUser('phase3-admin', 'Admin');
        $this->owner = $makeUser('phase3-owner', 'Owner');
        $this->kasir = $makeUser('phase3-kasir', 'Kasir');
        $this->product = Produk::create(['id_kategori_produk' => DB::table('kategori_produk')->value('id_kategori_produk'), 'kode_produk' => 'P3-'.uniqid(), 'nama_produk' => 'Phase 3 Product', 'harga' => 100, 'stok' => 0, 'stok_minimum' => 0, 'stok_maksimum' => 100, 'status_produk' => 'aktif']);
        $this->supplier = SupplierProduk::firstOrCreate(['kode_supplier_produk' => 'P3-SUP'], ['nama_supplier' => 'Phase 3 Supplier', 'status_supplier' => 'aktif']);
    }

    public function test_owner_is_read_only_and_kasir_is_denied(): void
    {
        $request = $this->approvedRequest(2);
        $purchase = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/pembelian-stok', $this->purchasePayload($request, [['id_produk' => $this->product->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 10]]))
            ->assertCreated()->json('data');
        $purchaseId = $purchase['id_pembelian_stok'];
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/pembelian-stok')->assertOk();
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/pembelian-stok/'.$purchaseId)->assertOk();
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pembelian-stok', [])->assertForbidden();
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/penerimaan-pembelian')->assertOk();
        $this->actingAs($this->kasir, 'sanctum')->getJson('/api/v1/pembelian-stok')->assertForbidden();
        $this->actingAs($this->kasir, 'sanctum')->getJson('/api/v1/pembelian-stok/'.$purchaseId)->assertForbidden();
        $this->actingAs($this->kasir, 'sanctum')->getJson('/api/v1/penerimaan-pembelian')->assertForbidden();
    }

    public function test_purchase_report_is_owner_only_with_light_list_and_full_detail(): void
    {
        $request = $this->approvedRequest(2);
        $purchase = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/pembelian-stok', $this->purchasePayload($request, [['id_produk' => $this->product->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 10]]))
            ->assertCreated()->json('data');

        $this->actingAs($this->owner, 'sanctum')
            ->getJson('/api/v1/reports/purchases')
            ->assertOk()
            ->assertJsonMissingPath('data.0.receipts')
            ->assertJsonMissingPath('data.0.adjustments');
        $this->actingAs($this->owner, 'sanctum')
            ->getJson('/api/v1/reports/purchases/'.$purchase['id_pembelian_stok'])
            ->assertOk()
            ->assertJsonPath('data.kode_pembelian', $purchase['kode_pembelian'])
            ->assertJsonPath('data.receipts', [])
            ->assertJsonMissingPath('data.adjustments');
        $this->actingAs($this->owner, 'sanctum')
            ->getJson('/api/v1/reports/purchases?date_from=2026-12-31&date_to=2026-01-01')
            ->assertUnprocessable();
        $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/reports/purchases')->assertForbidden();
        $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/reports/purchases/'.$purchase['id_pembelian_stok'])->assertForbidden();
        $this->actingAs($this->kasir, 'sanctum')->getJson('/api/v1/reports/purchases')->assertForbidden();
        $this->actingAs($this->kasir, 'sanctum')->getJson('/api/v1/reports/purchases/'.$purchase['id_pembelian_stok'])->assertForbidden();
    }

    public function test_duplicate_same_price_is_aggregated_and_different_price_is_rejected(): void
    {
        $request = $this->approvedRequest(10);
        $payload = $this->purchasePayload($request, [
            ['id_produk' => $this->product->id_produk, 'jumlah' => 2, 'harga_beli_satuan' => 10],
            ['id_produk' => $this->product->id_produk, 'jumlah' => 3, 'harga_beli_satuan' => 10.00],
        ]);
        $purchase = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok', $payload)->assertCreated()->json('data');
        $this->assertCount(1, $purchase['details']);
        $this->assertSame(5, (int) $purchase['details'][0]['jumlah']);
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok', $this->purchasePayload($request, [
            ['id_produk' => $this->product->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 10],
            ['id_produk' => $this->product->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 11],
        ]))->assertConflict();
    }

    public function test_inactive_product_and_cancel_update_locks_are_enforced(): void
    {
        $request = $this->approvedRequest(5);
        $this->product->update(['status_produk' => 'nonaktif']);
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok', $this->purchasePayload($request, [['id_produk' => $this->product->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 10]]))->assertConflict();
        $this->product->update(['status_produk' => 'aktif']);
        $purchase = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok', $this->purchasePayload($request, [['id_produk' => $this->product->id_produk, 'jumlah' => 2, 'harga_beli_satuan' => 10]]))->assertCreated()->json('data');
        $this->actingAs($this->admin, 'sanctum')->putJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'], ['id_supplier_produk' => $this->supplier->id_supplier_produk, 'metode_pembayaran' => 'transfer', 'details' => [['id_produk' => $this->product->id_produk, 'jumlah' => 3, 'harga_beli_satuan' => 12]]])->assertOk();
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/cancel', ['alasan_pembatalan' => 'Tidak jadi pesan'])->assertOk();
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/penerimaan', ['details' => [['id_detail_pembelian_stok' => $purchase['details'][0]['id_detail_pembelian_stok'], 'jumlah' => 1]]])->assertConflict();
        $this->assertSame(0, (int) $this->product->fresh()->stok);
    }

    public function test_update_quota_counts_only_other_ordered_purchases(): void
    {
        $request = $this->approvedRequest(10);
        $payload = fn (int $quantity) => $this->purchasePayload($request, [[
            'id_produk' => $this->product->id_produk,
            'jumlah' => $quantity,
            'harga_beli_satuan' => 10,
        ]]);
        $update = fn (int $purchaseId, int $quantity) => $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/pembelian-stok/'.$purchaseId, [
                'id_supplier_produk' => $this->supplier->id_supplier_produk,
                'metode_pembayaran' => 'tunai',
                'details' => [[
                    'id_produk' => $this->product->id_produk,
                    'jumlah' => $quantity,
                    'harga_beli_satuan' => 10,
                ]],
            ]);

        $current = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/pembelian-stok', $payload(2))
            ->assertCreated()->json('data');
        $otherDraft = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/pembelian-stok', $payload(3))
            ->assertCreated()->json('data');

        // A draft does not consume approval quota, so the current draft may
        // be expanded to the full approved quantity.
        $update($current['id_pembelian_stok'], 10)->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/pembelian-stok/'.$otherDraft['id_pembelian_stok'].'/cancel', [
                'alasan_pembatalan' => 'Draft tidak jadi dipakai',
            ])->assertOk();

        $ordered = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/pembelian-stok', $payload(3))
            ->assertCreated()->json('data');
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/pembelian-stok/'.$ordered['id_pembelian_stok'].'/confirm')
            ->assertOk();

        // The other ordered purchase consumes three units. The current draft
        // may use the remaining seven, but not eight.
        $update($current['id_pembelian_stok'], 7)->assertOk();
        $update($current['id_pembelian_stok'], 8)->assertConflict();
    }

    public function test_update_draft_can_decrease_and_reincrease_without_stock_mutation(): void
    {
        $request = $this->approvedRequest(10);
        $purchase = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/pembelian-stok', $this->purchasePayload($request, [[
                'id_produk' => $this->product->id_produk,
                'jumlah' => 6,
                'harga_beli_satuan' => 10,
            ]]))
            ->assertCreated()->json('data');

        $update = fn (int $quantity) => $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'], [
                'id_supplier_produk' => $this->supplier->id_supplier_produk,
                'metode_pembayaran' => 'transfer',
                'details' => [[
                    'id_produk' => $this->product->id_produk,
                    'jumlah' => $quantity,
                    'harga_beli_satuan' => 12,
                ]],
            ]);

        $update(2)->assertOk()->assertJsonPath('data.details.0.jumlah', 2);
        $this->assertSame(0, (int) $this->product->fresh()->stok);
        $update(10)->assertOk()->assertJsonPath('data.details.0.jumlah', 10);
        $this->assertSame(0, (int) $this->product->fresh()->stok);
    }

    public function test_update_respects_partial_approval_and_confirmed_purchase_lock(): void
    {
        $request = $this->approvedRequest(10, 4);
        $purchase = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/pembelian-stok', $this->purchasePayload($request, [[
                'id_produk' => $this->product->id_produk,
                'jumlah' => 2,
                'harga_beli_satuan' => 10,
            ]]))
            ->assertCreated()->json('data');

        $updatePayload = [
            'id_supplier_produk' => $this->supplier->id_supplier_produk,
            'metode_pembayaran' => 'tunai',
            'details' => [[
                'id_produk' => $this->product->id_produk,
                'jumlah' => 4,
                'harga_beli_satuan' => 10,
            ]],
        ];
        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'], $updatePayload)
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'], [
                ...$updatePayload,
                'details' => [[
                    'id_produk' => $this->product->id_produk,
                    'jumlah' => 5,
                    'harga_beli_satuan' => 10,
                ]],
            ])->assertConflict();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/confirm')
            ->assertOk();
        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'], $updatePayload)
            ->assertConflict();
    }

    public function test_update_after_other_purchase_is_confirmed_or_cancelled_uses_committed_status(): void
    {
        $request = $this->approvedRequest(10);
        $payload = fn (int $quantity) => $this->purchasePayload($request, [[
            'id_produk' => $this->product->id_produk,
            'jumlah' => $quantity,
            'harga_beli_satuan' => 10,
        ]]);
        $update = fn (int $purchaseId, int $quantity) => $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/pembelian-stok/'.$purchaseId, [
                'id_supplier_produk' => $this->supplier->id_supplier_produk,
                'metode_pembayaran' => 'tunai',
                'details' => [[
                    'id_produk' => $this->product->id_produk,
                    'jumlah' => $quantity,
                    'harga_beli_satuan' => 10,
                ]],
            ]);

        $current = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok', $payload(2))->assertCreated()->json('data');
        $other = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok', $payload(3))->assertCreated()->json('data');
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok/'.$other['id_pembelian_stok'].'/confirm')->assertOk();
        $update($current['id_pembelian_stok'], 8)->assertConflict();

        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok/'.$other['id_pembelian_stok'].'/cancel', [
            'alasan_pembatalan' => 'Melepaskan quota',
        ])->assertOk();
        $update($current['id_pembelian_stok'], 10)->assertOk();
    }

    public function test_partial_receipt_immutability_without_purchase_adjustment(): void
    {
        $request = $this->approvedRequest(5);
        $purchase = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok', $this->purchasePayload($request, [['id_produk' => $this->product->id_produk, 'jumlah' => 5, 'harga_beli_satuan' => 10]]))->assertCreated()->json('data');
        $detailId = $purchase['details'][0]['id_detail_pembelian_stok'];
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/confirm')->assertOk();
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/penerimaan', ['details' => [['id_detail_pembelian_stok' => $detailId, 'jumlah' => 3]]])->assertCreated();
        $this->actingAs($this->admin, 'sanctum')->putJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'], ['id_supplier_produk' => $this->supplier->id_supplier_produk, 'metode_pembayaran' => 'transfer', 'details' => [['id_produk' => $this->product->id_produk, 'jumlah' => 5, 'harga_beli_satuan' => 12]]])->assertConflict();
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/adjustments', [])->assertNotFound();
    }

    public function test_invalid_purchase_validation_does_not_allocate_purchase_code(): void
    {
        $request = $this->approvedRequest(5);
        $date = now('Asia/Jakarta')->toDateString();
        $before = (int) DB::connection('counter')->table('counter_kode')->where(['jenis_kode' => 'PUR', 'tanggal_kode' => $date])->value('nilai_terakhir');
        $invalid = $this->purchasePayload($request, [
            ['id_produk' => $this->product->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 10],
            ['id_produk' => $this->product->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 11],
        ]);
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok', $invalid)->assertConflict();
        $afterRollback = (int) DB::connection('counter')->table('counter_kode')->where(['jenis_kode' => 'PUR', 'tanggal_kode' => $date])->value('nilai_terakhir');
        // The conflicting prices are rejected by normalizePurchaseDetails() before
        // the PUR counter is allocated. This is validation, not a rollback after
        // code allocation.
        $this->assertSame($before, $afterRollback);
        $purchase = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok', $this->purchasePayload($request, [['id_produk' => $this->product->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 10]]))->assertCreated()->json('data');
        $this->assertMatchesRegularExpression('/^PUR-\d{8}-\d{4}$/', $purchase['kode_pembelian']);
        $this->assertSame($afterRollback + 1, (int) DB::connection('counter')->table('counter_kode')->where(['jenis_kode' => 'PUR', 'tanggal_kode' => $date])->value('nilai_terakhir'));
    }

    public function test_idempotency_key_creates_one_purchase_and_replays_same_response(): void
    {
        $this->requireIdempotencySchema();
        $request = $this->approvedRequest(3);
        $payload = $this->purchasePayload($request, [['id_produk' => $this->product->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 10]]);
        $key = 'phase3-idempotency-'.bin2hex(random_bytes(8));
        $first = $this->actingAs($this->admin, 'sanctum')
            ->withHeaders(['Idempotency-Key' => $key])
            ->postJson('/api/v1/pembelian-stok', $payload)
            ->assertCreated()->json('data');
        $date = now('Asia/Jakarta')->toDateString();
        $counterAfterFirst = (int) DB::connection('counter')->table('counter_kode')->where(['jenis_kode' => 'PUR', 'tanggal_kode' => $date])->value('nilai_terakhir');
        $second = $this->actingAs($this->admin, 'sanctum')
            ->withHeaders(['Idempotency-Key' => $key])
            ->postJson('/api/v1/pembelian-stok', $payload)
            ->assertCreated()->json('data');

        $this->assertSame($first, $second);
        $this->assertSame(1, DB::table('pembelian_stok')->where('id_permintaan', $request['id_permintaan'])->count());
        $this->assertSame($counterAfterFirst, (int) DB::connection('counter')->table('counter_kode')->where(['jenis_kode' => 'PUR', 'tanggal_kode' => $date])->value('nilai_terakhir'));
    }

    public function test_committed_purchase_can_be_reconciled_after_delivery_is_discarded(): void
    {
        $this->requireIdempotencySchema();
        $request = $this->approvedRequest(3);
        $payload = $this->purchasePayload($request, [['id_produk' => $this->product->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 10]]);
        $key = 'phase3-response-lost-'.bin2hex(random_bytes(8));

        // Call the transactional service directly so the test can discard the
        // returned value only after the service transaction has committed.
        // The following HTTP request represents the client reconciliation.
        $created = app(InventoryPurchasingService::class)->purchase(
            $this->admin->id_pengguna,
            $payload,
            $key,
            'response-lost-test',
        );
        $purchaseId = $created->id_pembelian_stok;
        $this->assertSame(1, DB::table('pembelian_stok')->where('id_pembelian_stok', $purchaseId)->count());
        $this->assertSame('completed', DB::table('idempotency_keys')->where('key', $key)->value('status'));

        $replayed = $this->actingAs($this->admin, 'sanctum')
            ->withHeaders(['Idempotency-Key' => $key])
            ->postJson('/api/v1/pembelian-stok', $payload)
            ->assertCreated()
            ->json('data');

        $this->assertSame($purchaseId, $replayed['id_pembelian_stok']);
        $this->assertSame(1, DB::table('pembelian_stok')->where('id_permintaan', $request['id_permintaan'])->count());
        $this->assertSame($purchaseId, DB::table('idempotency_keys')->where('key', $key)->value('id_pembelian_stok'));
    }

    public function test_same_idempotency_key_with_different_payload_returns_conflict(): void
    {
        $this->requireIdempotencySchema();
        $request = $this->approvedRequest(3);
        $key = 'phase3-idempotency-hash-'.bin2hex(random_bytes(8));
        $payload = $this->purchasePayload($request, [['id_produk' => $this->product->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 10]]);
        $this->actingAs($this->admin, 'sanctum')->withHeaders(['Idempotency-Key' => $key])->postJson('/api/v1/pembelian-stok', $payload)->assertCreated();
        $payload['details'][0]['jumlah'] = 2;
        $this->actingAs($this->admin, 'sanctum')->withHeaders(['Idempotency-Key' => $key])->postJson('/api/v1/pembelian-stok', $payload)->assertConflict();
    }

    public function test_retry_after_idempotent_transaction_rollback_uses_same_key(): void
    {
        $this->requireIdempotencySchema();
        $request = $this->approvedRequest(3);
        $payload = $this->purchasePayload($request, [['id_produk' => $this->product->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 10]]);
        $key = 'phase3-idempotency-rollback-'.bin2hex(random_bytes(8));
        $failed = false;
        Event::listen('Illuminate\\Database\\Events\\QueryExecuted', function ($event) use (&$failed): void {
            if (! $failed && str_contains(strtolower($event->sql), 'insert into `detail_pembelian_stok`')) {
                $failed = true;
                throw new \RuntimeException('Injected purchase detail failure');
            }
        });
        $this->actingAs($this->admin, 'sanctum')->withHeaders(['Idempotency-Key' => $key])->postJson('/api/v1/pembelian-stok', $payload)->assertServerError();
        $this->assertSame(0, DB::table('idempotency_keys')->where('key', $key)->count());
        $this->assertSame(0, DB::table('pembelian_stok')->where('id_permintaan', $request['id_permintaan'])->count());

        $purchase = $this->actingAs($this->admin, 'sanctum')->withHeaders(['Idempotency-Key' => $key])->postJson('/api/v1/pembelian-stok', $payload)->assertCreated()->json('data');
        $this->assertNotEmpty($purchase['id_pembelian_stok']);
        $this->assertSame(1, DB::table('pembelian_stok')->where('id_permintaan', $request['id_permintaan'])->count());
    }

    public function test_idempotency_identity_is_scoped_to_user(): void
    {
        $this->requireIdempotencySchema();
        $request = $this->approvedRequest(3);
        $adminTwo = Pengguna::create(['username' => 'phase3-admin-two-'.bin2hex(random_bytes(4)), 'id_role' => DB::table('role')->where('nama_role', 'Admin')->value('id_role'), 'password' => Hash::make('password'), 'nama_lengkap' => 'Admin Phase 3 Two', 'email' => null]);
        $key = 'phase3-idempotency-user-'.bin2hex(random_bytes(8));
        $payload = $this->purchasePayload($request, [['id_produk' => $this->product->id_produk, 'jumlah' => 1, 'harga_beli_satuan' => 10]]);
        $this->actingAs($this->admin, 'sanctum')->withHeaders(['Idempotency-Key' => $key])->postJson('/api/v1/pembelian-stok', $payload)->assertCreated();
        $this->actingAs($adminTwo, 'sanctum')->withHeaders(['Idempotency-Key' => $key])->postJson('/api/v1/pembelian-stok', $payload)->assertCreated();
        $this->assertSame(2, DB::table('pembelian_stok')->where('id_permintaan', $request['id_permintaan'])->count());
    }

    public function test_allocated_receipt_code_is_not_reused_after_business_rollback(): void
    {
        $request = $this->approvedRequest(2);
        $purchase = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok', $this->purchasePayload($request, [['id_produk' => $this->product->id_produk, 'jumlah' => 2, 'harga_beli_satuan' => 10]]))->assertCreated()->json('data');
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/confirm')->assertOk();
        $date = now('Asia/Jakarta')->toDateString();
        $before = (int) DB::connection('counter')->table('counter_kode')->where(['jenis_kode' => 'RCV', 'tanggal_kode' => $date])->value('nilai_terakhir');
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/penerimaan', ['details' => [['id_detail_pembelian_stok' => 99999999, 'jumlah' => 1]]])->assertConflict();
        $afterRollback = (int) DB::connection('counter')->table('counter_kode')->where(['jenis_kode' => 'RCV', 'tanggal_kode' => $date])->value('nilai_terakhir');
        $this->assertSame($before + 1, $afterRollback);
        $receipt = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/pembelian-stok/'.$purchase['id_pembelian_stok'].'/penerimaan', ['details' => [['id_detail_pembelian_stok' => $purchase['details'][0]['id_detail_pembelian_stok'], 'jumlah' => 1]]])->assertCreated()->json('data');
        $this->assertMatchesRegularExpression('/^RCV-\d{8}-\d{4}$/', $receipt['kode_penerimaan']);
        $this->assertSame($afterRollback + 1, (int) DB::connection('counter')->table('counter_kode')->where(['jenis_kode' => 'RCV', 'tanggal_kode' => $date])->value('nilai_terakhir'));
    }

    private function approvedRequest(int $requested, ?int $approved = null): array
    {
        $request = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/permintaan-pembelian', ['details' => [['id_produk' => $this->product->id_produk, 'jumlah_diminta' => $requested]]])->assertCreated()->json('data');
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/permintaan-pembelian/'.$request['id_permintaan'].'/keputusan', ['status' => 'disetujui', 'details' => [['id_detail_permintaan' => $request['details'][0]['id_detail_permintaan'], 'jumlah_disetujui' => $approved ?? $requested]]])->assertOk();

        return $request;
    }

    private function purchasePayload(array $request, array $details): array
    {
        return ['id_permintaan' => $request['id_permintaan'], 'id_supplier_produk' => $this->supplier->id_supplier_produk, 'metode_pembayaran' => 'tunai', 'details' => $details];
    }

    private function requireIdempotencySchema(): void
    {
        if (! Schema::hasTable('idempotency_keys')) {
            $this->markTestSkipped('idempotency_keys migration has not been applied to the configured testing database.');
        }
    }
}
