<?php

namespace Tests\Feature;

use App\Models\{DetailPenerimaanPembelian, DetailPembelianStok, DetailStokAwal, Member, MemberCheckin, Pengguna, Produk};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_dashboard_requires_authentication_and_allows_supported_roles(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();

        foreach ([['owner', 'Owner'], ['admin1', 'Admin'], ['kasir1', 'Kasir']] as [$username, $role]) {
            $this->actingAs(Pengguna::where('username', $username)->firstOrFail(), 'sanctum')
                ->getJson('/api/v1/dashboard')
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.role', $role)
                ->assertJsonPath('data.period.type', 'today')
                ->assertJsonStructure(['success', 'message', 'data', 'errors', 'meta']);
        }
    }

    public function test_owner_period_contract_validates_and_reports_inventory_as_current_snapshot(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/dashboard?period=last_7_days')
            ->assertOk()
            ->assertJsonPath('data.period.type', 'last_7_days')
            ->assertJsonPath('data.kpis.purchase_expense.available', true)
            ->assertJsonPath('data.kpis.purchase_expense.label', 'Pengeluaran pembelian')
            ->assertJsonPath('data.kpis.purchase_expense.amount', fn ($value) => is_string($value))
            ->assertJsonPath('data.kpis.purchase_total_value', fn ($value) => is_string($value))
            ->assertJsonPath('data.kpis.purchase_outstanding', fn ($value) => is_string($value))
            ->assertJsonStructure(['data' => ['kpis' => ['inventory_asset_value', 'hpp_complete', 'product_profit']]]);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/dashboard?period=custom&start=2026-11-03&end=2026-11-01')
            ->assertUnprocessable();

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/dashboard?period=custom&start=2026-11-03')
            ->assertUnprocessable();
    }

    public function test_admin_and_cashier_use_today_even_when_owner_period_is_requested(): void
    {
        foreach ([['admin1', 'Admin'], ['kasir1', 'Kasir']] as [$username, $role]) {
            $this->actingAs(Pengguna::where('username', $username)->firstOrFail(), 'sanctum')
                ->getJson('/api/v1/dashboard?period=last_7_days')
                ->assertOk()
                ->assertJsonPath('data.role', $role)
                ->assertJsonPath('data.period.type', 'today');
        }
    }

    public function test_cashier_dashboard_separates_visit_statuses(): void
    {
        $cashier = Pengguna::where('username', 'kasir1')->firstOrFail();

        $this->actingAs($cashier, 'sanctum')
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'kpis' => [
                        'active_members',
                        'today_checkins',
                        'visits' => ['total_visits', 'successful_visits', 'pending_visits', 'cancelled_visits'],
                        'sales',
                        'membership_payments',
                    ],
                ],
            ]);
    }

    public function test_owner_dashboard_includes_unique_membership_and_product_kpis(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $member = Member::where('status_member', 'aktif')->firstOrFail();
        $package = DB::table('paket_membership')->where('status_paket', 'aktif')->first();
        if ($package !== null) {
            DB::table('membership')->insert([
                'id_member' => $member->id_member,
                'id_paket_membership' => $package->id_paket_membership,
                'harga_paket_snapshot' => $package->harga,
                'durasi_paket_snapshot' => $package->durasi,
                'tanggal_mulai' => now('Asia/Jakarta')->toDateString(),
                'tanggal_berakhir' => now('Asia/Jakarta')->addDays(30)->toDateString(),
                'status_membership' => 'aktif',
            ]);
        }

        $response = $this->actingAs($owner, 'sanctum')->getJson('/api/v1/dashboard')->assertOk();
        $this->assertArrayHasKey('total_registered_members', $response->json('data.kpis'));
        $this->assertArrayHasKey('valid_memberships', $response->json('data.kpis'));
        $this->assertArrayHasKey('expired_memberships', $response->json('data.kpis'));
        $this->assertArrayHasKey('total_registered_products', $response->json('data.kpis'));
        $this->assertArrayNotHasKey('discontinued_products', $response->json('data.kpis'));
        $this->assertArrayHasKey('product_transactions', $response->json('data.kpis'));
        $this->assertArrayHasKey('active_members', $response->json('data.kpis'));
        $this->assertArrayHasKey('today_checkins', $response->json('data.kpis'));
        $this->assertArrayHasKey('new_members', $response->json('data.kpis'));
        $this->assertArrayHasKey('today_visits', $response->json('data.kpis'));
    }

    public function test_owner_operational_kpis_use_registration_and_non_member_visit_dates(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $operator = Pengguna::where('username', 'kasir1')->firstOrFail();
        $inside = Member::create([
            'kode_member' => 'MBR-DASH-'.uniqid(),
            'nama_member' => 'Dashboard Period Member',
            'tanggal_daftar' => '2999-12-15',
            'status_member' => 'aktif',
        ]);
        Member::create([
            'kode_member' => 'MBR-DASH-OLD-'.uniqid(),
            'nama_member' => 'Dashboard Old Member',
            'tanggal_daftar' => '2999-12-01',
            'status_member' => 'aktif',
        ]);
        DB::table('visits')->insert([
            [
                'id_pengguna' => $operator->id_pengguna,
                'kode_visit' => 'VIS-DASH-'.uniqid(),
                'tanggal_kunjungan' => '2999-12-15 10:00:00',
                'biaya_masuk' => 10000,
                'metode_pembayaran' => 'tunai',
                'status_pembayaran' => 'berhasil',
            ],
            [
                'id_pengguna' => $operator->id_pengguna,
                'kode_visit' => 'VIS-DASH-OLD-'.uniqid(),
                'tanggal_kunjungan' => '2999-12-01 10:00:00',
                'biaya_masuk' => 10000,
                'metode_pembayaran' => 'tunai',
                'status_pembayaran' => 'berhasil',
            ],
        ]);

        $response = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/dashboard?period=custom&start=2999-12-15&end=2999-12-15')
            ->assertOk();

        $this->assertSame(1, $response->json('data.kpis.new_members'));
        $this->assertSame(1, $response->json('data.kpis.today_visits'));
        $this->assertSame(1, DB::table('members')->whereBetween('tanggal_daftar', ['2999-12-15', '2999-12-15'])->count());
        $this->assertSame(1, DB::table('visits')->whereBetween('tanggal_kunjungan', ['2999-12-15 00:00:00', '2999-12-15 23:59:59'])->count());
    }

    public function test_member_status_is_read_only_and_restricted_to_cashier(): void
    {
        $member = Member::firstOrFail();
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();
        $owner = Pengguna::where('username', 'owner')->firstOrFail();

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/v1/member-status?id_member='.$member->id_member)
            ->assertOk()
            ->assertJsonPath('data.id_member', $member->id_member)
            ->assertJsonStructure(['data' => ['membership', 'rfid']]);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/member-status?id_member='.$member->id_member)
            ->assertForbidden();

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/v1/member-status?id_member='.$member->id_member.'&kode_member='.$member->kode_member)
            ->assertUnprocessable();
    }

    public function test_member_mutation_access_is_admin_and_cashier_only_while_deactivation_is_admin_only(): void
    {
        $member = Member::where('status_member', 'aktif')->firstOrFail();
        $payload = ['nama_member' => 'Access Test Member'];

        $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum')
            ->postJson('/api/v1/members', $payload)->assertForbidden();
        $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum')
            ->putJson('/api/v1/members/'.$member->id_member, $payload)->assertForbidden();
        $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum')
            ->postJson('/api/v1/members/'.$member->id_member.'/deactivate')->assertForbidden();
        $this->actingAs(Pengguna::where('username', 'kasir1')->firstOrFail(), 'sanctum')
            ->postJson('/api/v1/members/'.$member->id_member.'/deactivate')->assertForbidden();
        $this->actingAs(Pengguna::where('username', 'kasir1')->firstOrFail(), 'sanctum')
            ->getJson('/api/v1/members')->assertOk();
        $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum')
            ->getJson('/api/v1/members/'.$member->id_member)->assertOk();
    }

    public function test_dashboard_kpis_are_reconciled_from_isolated_transaction_fixture(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $kasirId = Pengguna::where('username', 'kasir1')->value('id_pengguna');
        $product = Produk::where('status_produk', 'aktif')->firstOrFail();

        $opening = DB::table('stok_awal')->insertGetId([
            'id_pengguna' => $kasirId,
            'kode_stok_awal' => 'STK-DASH-'.uniqid(),
            'tanggal_pencatatan' => '2026-11-07 08:00:00',
            'status_stok_awal' => 'posted',
        ], 'id_stok_awal');
        DetailStokAwal::create([
            'id_stok_awal' => $opening,
            'id_produk' => $product->id_produk,
            'jumlah' => 5,
            'harga_perolehan_satuan' => 100,
            'subtotal' => 500,
            'qty_tersisa' => 3,
        ]);

        $request = DB::table('permintaan_pembelian')->insertGetId([
            'id_pengaju' => $kasirId,
            'kode_permintaan' => 'PRQ-DASH-'.uniqid(),
            'tanggal_permintaan' => '2026-11-07 08:00:00',
            'status_permintaan' => 'pending',
        ], 'id_permintaan');
        $purchase = DB::table('pembelian_stok')->insertGetId([
            'id_permintaan' => $request,
            'id_supplier_produk' => DB::table('supplier_produk')->value('id_supplier_produk'),
            'id_pengguna' => $kasirId,
            'kode_pembelian' => 'PUR-DASH-'.uniqid(),
            'tanggal_pembelian' => '2026-11-07 08:00:00',
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'belum_lunas',
            'total_harga' => 400,
            'status_penerimaan' => 'selesai_diterima',
        ], 'id_pembelian_stok');
        $purchaseDetail = DetailPembelianStok::create([
            'id_pembelian_stok' => $purchase,
            'id_produk' => $product->id_produk,
            'jumlah' => 4,
            'harga_beli_satuan' => 100,
            'subtotal' => 400,
        ]);
        $receipt = DB::table('penerimaan_pembelian')->insertGetId([
            'id_pembelian_stok' => $purchase,
            'id_penerima' => $kasirId,
            'kode_penerimaan' => 'RCV-DASH-'.uniqid(),
            'tanggal_penerimaan' => '2026-11-07 08:00:00',
        ], 'id_penerimaan');
        DetailPenerimaanPembelian::create([
            'id_penerimaan' => $receipt,
            'id_detail_pembelian_stok' => $purchaseDetail->id_detail_pembelian_stok,
            'jumlah' => 4,
            'qty_tersisa' => 2,
        ]);

        $response = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/dashboard?period=custom&start=2026-11-07&end=2026-11-07')
            ->assertOk();

        $expectedInventory = (float) DB::table('detail_stok_awal')
            ->join('stok_awal', 'stok_awal.id_stok_awal', '=', 'detail_stok_awal.id_stok_awal')
            ->where('stok_awal.status_stok_awal', 'posted')->where('qty_tersisa', '>', 0)
            ->sum(DB::raw('qty_tersisa * harga_perolehan_satuan'));
        $expectedInventory += (float) DB::table('detail_penerimaan_pembelian AS dp')
            ->join('detail_pembelian_stok AS dps', 'dps.id_detail_pembelian_stok', '=', 'dp.id_detail_pembelian_stok')
            ->where('dp.qty_tersisa', '>', 0)
            ->sum(DB::raw('dp.qty_tersisa * dps.harga_beli_satuan'));

        $this->assertSame(number_format($expectedInventory, 2, '.', ''), $response->json('data.kpis.inventory_asset_value'));
        $this->assertTrue($response->json('data.kpis.purchase_expense.available'));
        $this->assertIsString($response->json('data.kpis.purchase_expense.amount'));
        $this->assertIsString($response->json('data.kpis.purchase_total_value'));
        $this->assertIsString($response->json('data.kpis.purchase_outstanding'));
    }

    public function test_owner_purchase_financial_kpis_use_independent_business_dates_and_statuses(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $userId = Pengguna::where('username', 'admin1')->value('id_pengguna');
        $requestId = DB::table('permintaan_pembelian')->insertGetId([
            'id_pengaju' => $userId,
            'kode_permintaan' => 'PRQ-FIN-'.uniqid(),
            'tanggal_permintaan' => '2999-11-10 08:00:00',
            'status_permintaan' => 'disetujui',
        ], 'id_permintaan');
        $supplierId = DB::table('supplier_produk')->value('id_supplier_produk');
        $purchase = function (string $code, string $date, string $payment, string $status, float $total, ?string $paidAt = null) use ($requestId, $userId, $supplierId): void {
            DB::table('pembelian_stok')->insert([
                'id_permintaan' => $requestId,
                'id_supplier_produk' => $supplierId,
                'id_pengguna' => $userId,
                'kode_pembelian' => $code,
                'tanggal_pembelian' => $date,
                'metode_pembayaran' => 'transfer',
                'status_pembayaran' => $payment,
                'total_harga' => $total,
                'status_penerimaan' => 'belum_diterima',
                'status_pembelian' => $status,
                'tanggal_pelunasan' => $paidAt,
            ]);
        };

        $purchase('PUR-FIN-A-'.uniqid(), '2999-11-10 08:00:00', 'belum_lunas', 'dipesan', 8500000);
        $purchase('PUR-FIN-B-'.uniqid(), '2999-11-11 08:00:00', 'lunas', 'dipesan', 3875000, '2999-11-15 10:00:00');
        $purchase('PUR-FIN-C-'.uniqid(), '2999-11-12 08:00:00', 'belum_lunas', 'draft', 2000000);
        $purchase('PUR-FIN-D-'.uniqid(), '2999-11-12 08:00:00', 'belum_lunas', 'dibatalkan', 1000000);

        $response = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/dashboard?period=custom&start=2999-11-10&end=2999-11-15')
            ->assertOk();

        $this->assertSame('12375000.00', $response->json('data.kpis.purchase_total_value'));
        $this->assertSame('3875000.00', $response->json('data.kpis.purchase_expense.amount'));
        $this->assertSame('8500000.00', $response->json('data.kpis.purchase_outstanding'));
    }

    public function test_purchase_expense_uses_settlement_period_while_total_uses_purchase_period(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $userId = Pengguna::where('username', 'admin1')->value('id_pengguna');
        $requestId = DB::table('permintaan_pembelian')->insertGetId([
            'id_pengaju' => $userId,
            'kode_permintaan' => 'PRQ-FIN-DATE-'.uniqid(),
            'tanggal_permintaan' => '2999-12-01 08:00:00',
            'status_permintaan' => 'disetujui',
        ], 'id_permintaan');
        DB::table('pembelian_stok')->insert([
            'id_permintaan' => $requestId,
            'id_supplier_produk' => DB::table('supplier_produk')->value('id_supplier_produk'),
            'id_pengguna' => $userId,
            'kode_pembelian' => 'PUR-FIN-DATE-'.uniqid(),
            'tanggal_pembelian' => '2999-12-01 08:00:00',
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'lunas',
            'total_harga' => 500,
            'status_penerimaan' => 'selesai_diterima',
            'status_pembelian' => 'dipesan',
            'tanggal_pelunasan' => '2999-12-15 08:00:00',
        ]);

        $response = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/dashboard?period=custom&start=2999-12-15&end=2999-12-15')
            ->assertOk();

        $this->assertSame('0.00', $response->json('data.kpis.purchase_total_value'));
        $this->assertSame('500.00', $response->json('data.kpis.purchase_expense.amount'));
        $this->assertSame('0.00', $response->json('data.kpis.purchase_outstanding'));
    }

    public function test_checkin_dashboard_uses_rows_without_inventing_a_status_column(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();
        $member = Member::where('status_member', 'aktif')->firstOrFail();
        $cardId = DB::table('rfid_cards')->where('id_member', $member->id_member)->value('id_rfid_cards');
        if ($cardId === null) {
            $cardId = DB::table('rfid_cards')->insertGetId([
                'id_member' => $member->id_member,
                'uuid_kartu' => 'DASH-RFID-'.uniqid(),
                'tanggal_terbit' => now('Asia/Jakarta'),
                'status_kartu' => 'aktif',
            ], 'id_rfid_cards');
        }

        MemberCheckin::create([
            'id_pengguna' => $kasir->id_pengguna,
            'id_member' => $member->id_member,
            'id_rfid_cards' => $cardId,
            'kode_member_checkins' => 'CHK-DASH-'.uniqid(),
            'tanggal_checkin' => now('Asia/Jakarta'),
        ]);

        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('members_checkins', 'status_checkin'));
        $this->actingAs($kasir, 'sanctum')->getJson('/api/v1/dashboard')->assertOk();
    }
}
