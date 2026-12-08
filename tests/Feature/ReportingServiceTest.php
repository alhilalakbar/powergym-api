<?php

namespace Tests\Feature;

use App\Models\DetailPenjualan;
use App\Models\Membership;
use App\Models\PaketMembership;
use App\Models\PembayaranMembership;
use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\Visit;
use App\Services\ReportingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class ReportingServiceTest extends TestCase
{
    use DatabaseTransactions;

    private ReportingService $reporting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reporting = app(ReportingService::class);
    }

    public function test_summary_aggregates_three_revenue_sources_and_excludes_pending_cancelled_and_null_timestamp(): void
    {
        $active = Produk::where('status_produk', 'aktif')->firstOrFail();
        $inactive = Produk::create([
            'id_kategori_produk' => $active->id_kategori_produk,
            'kode_produk' => 'PRD-REPORT-INACTIVE-'.uniqid(),
            'nama_produk' => 'Produk laporan nonaktif',
            'harga' => 500,
            'stok_minimum' => 0,
            'stok_maksimum' => 100,
            'status_produk' => 'nonaktif',
        ]);
        $this->sale('SLS-REPORT-OK', $active, 2, '200.00', '20.00', 'berhasil', '2026-11-10 10:00:00', 'tunai');
        $this->sale('SLS-REPORT-PENDING', $active, 1, '100.00', null, 'pending', null, 'qris');
        $this->sale('SLS-REPORT-CANCEL', $active, 1, '100.00', '20.00', 'dibatalkan', '2026-11-10 11:00:00', 'tunai');
        $this->sale('SLS-REPORT-NO-TIME', $active, 1, '100.00', '20.00', 'berhasil', null, 'tunai');
        $this->sale('SLS-REPORT-INACTIVE', $inactive, 1, '500.00', '50.00', 'berhasil', '2026-10-10 12:00:00', 'tunai');
        $this->membershipPayment('2026-11-10 13:00:00', 300, 'tunai');
        $this->visit('2026-11-10 14:00:00', 150, 'qris');

        $summary = $this->reporting->summary('2026-11-10', '2026-11-10');

        $this->assertSame('200.00', $summary['product_revenue']);
        $this->assertSame('300.00', $summary['membership_revenue']);
        $this->assertSame('150.00', $summary['visit_revenue']);
        $this->assertSame('650.00', $summary['total_revenue']);
        $this->assertSame('40.00', $summary['total_hpp']);
        $this->assertSame('160.00', $summary['product_profit']);
        $this->assertSame(2, $summary['product_units_sold']);
        $this->assertSame(1, $summary['members_with_payment']);
        $this->assertSame(1, $summary['non_member_visits']);
    }

    public function test_null_hpp_marks_product_profit_incomplete_without_fabricating_profit(): void
    {
        $product = Produk::where('status_produk', 'aktif')->firstOrFail();
        $this->sale('SLS-REPORT-NULL-HPP', $product, 1, '100.00', null, 'berhasil', '2026-11-11 10:00:00', 'tunai');

        $summary = $this->reporting->summary('2026-11-11', '2026-11-11');
        $analysis = $this->reporting->productAnalysis('2026-11-11', '2026-11-11', 'all');

        $this->assertFalse($summary['hpp_complete']);
        $this->assertNull($summary['product_profit']);
        $this->assertNull($summary['total_hpp']);
        $this->assertCount(1, $summary['successful_sales_with_null_hpp']);
        $this->assertFalse($analysis[0]['hpp_complete']);
        $this->assertNull($analysis[0]['hpp']);
        $this->assertNull($analysis[0]['profit']);
    }

    public function test_trend_uses_success_timestamp_and_custom_interval_rules(): void
    {
        $product = Produk::where('status_produk', 'aktif')->firstOrFail();
        $this->sale('SLS-REPORT-TREND-1', $product, 1, '10.00', '2.00', 'berhasil', '2026-11-01 09:30:00', 'tunai');
        $this->sale('SLS-REPORT-TREND-2', $product, 1, '20.00', '2.00', 'berhasil', '2026-11-02 10:30:00', 'tunai');
        $this->assertSame('10.00', $this->reporting->revenueTrend('daily', '2026-11-01', '2026-11-01')[0]['product_revenue']);
        $this->assertCount(2, $this->reporting->revenueTrend('custom', '2026-11-01', '2026-11-02'));
        $this->assertSame('2026-11-01', $this->reporting->revenueTrend('monthly', '2026-11-01', '2026-11-01')[0]['period']);
        $this->assertSame('2026-11', $this->reporting->revenueTrend('yearly', '2026-11-01', '2026-11-30')[0]['period']);
        $this->assertGreaterThan(1, count($this->reporting->revenueTrend('custom', '2026-11-01', '2026-12-31')));
    }

    public function test_comparison_handles_previous_period_and_zero_without_division_by_zero(): void
    {
        $product = Produk::where('status_produk', 'aktif')->firstOrFail();
        $this->sale('SLS-REPORT-CURRENT', $product, 1, '150.00', '10.00', 'berhasil', '2026-11-02 10:00:00', 'tunai');
        $comparison = $this->reporting->comparison('daily', '2026-11-02', '2026-11-02');
        $this->assertSame('150.00', $comparison['current']);
        $this->assertSame('0.00', $comparison['previous']);
        $this->assertNull($comparison['percentage_change']);
        $this->assertSame('naik', $comparison['direction']);
        $this->expectException(InvalidArgumentException::class);
        $this->reporting->summary('2026-11-03', '2026-11-02');
    }

    public function test_comparison_uses_previous_calendar_month_year_and_equal_custom_duration(): void
    {
        $product = Produk::where('status_produk', 'aktif')->firstOrFail();
        $this->sale('SLS-REPORT-MONTH-PREV', $product, 1, '100.00', '10.00', 'berhasil', '2026-10-15 10:00:00', 'tunai');
        $this->sale('SLS-REPORT-MONTH-CURRENT', $product, 1, '200.00', '10.00', 'berhasil', '2026-11-15 10:00:00', 'tunai');
        $monthly = $this->reporting->comparison('monthly', '2026-11-01', '2026-11-30');
        $this->assertSame('200.00', $monthly['current']);
        $this->assertSame('100.00', $monthly['previous']);
        $this->assertSame(100.0, $monthly['percentage_change']);

        $this->sale('SLS-REPORT-YEAR-PREV', $product, 1, '300.00', '10.00', 'berhasil', '2029-06-15 10:00:00', 'tunai');
        $this->sale('SLS-REPORT-YEAR-CURRENT', $product, 1, '400.00', '10.00', 'berhasil', '2030-06-15 10:00:00', 'tunai');
        $yearly = $this->reporting->comparison('yearly', '2030-01-01', '2030-12-31');
        $this->assertSame('400.00', $yearly['current'], json_encode($yearly));
        $this->assertSame('300.00', $yearly['previous']);

        $this->sale('SLS-REPORT-CUSTOM-PREV', $product, 1, '50.00', '10.00', 'berhasil', '2026-11-10 10:00:00', 'tunai');
        $this->sale('SLS-REPORT-CUSTOM-CURRENT', $product, 1, '80.00', '10.00', 'berhasil', '2026-11-11 10:00:00', 'tunai');
        $custom = $this->reporting->comparison('custom', '2026-11-11', '2026-11-11');
        $this->assertSame('80.00', $custom['current']);
        $this->assertSame('50.00', $custom['previous']);
    }

    public function test_period_boundaries_are_inclusive_in_wib_and_null_timestamp_is_excluded(): void
    {
        $product = Produk::where('status_produk', 'aktif')->firstOrFail();
        $this->sale('SLS-REPORT-START', $product, 1, '10.00', '1.00', 'berhasil', '2026-11-10 00:00:00', 'tunai');
        $this->sale('SLS-REPORT-END', $product, 1, '20.00', '2.00', 'berhasil', '2026-11-10 23:59:59', 'tunai');
        $this->sale('SLS-REPORT-BEFORE', $product, 1, '30.00', '3.00', 'berhasil', '2026-11-09 23:59:59', 'tunai');
        $this->sale('SLS-REPORT-AFTER', $product, 1, '40.00', '4.00', 'berhasil', '2026-11-11 00:00:00', 'tunai');
        $this->sale('SLS-REPORT-NULL-BOUNDARY', $product, 1, '50.00', '5.00', 'berhasil', null, 'tunai');

        $summary = $this->reporting->summary('2026-11-10', '2026-11-10');
        $this->assertSame('30.00', $summary['product_revenue']);
        $this->assertSame(2, $summary['product_units_sold']);
    }

    public function test_payment_methods_remain_separated_by_category_and_details_filter_and_paginate(): void
    {
        $product = Produk::where('status_produk', 'aktif')->firstOrFail();
        $this->sale('SLS-REPORT-METHOD', $product, 1, '100.00', '10.00', 'berhasil', '2026-11-12 10:00:00', 'tunai');
        $this->membershipPayment('2026-11-12 11:00:00', 200, 'qris');
        $this->visit('2026-11-12 12:00:00', 150, 'tunai');
        $methods = $this->reporting->paymentMethodAnalysis('2026-11-12', '2026-11-12');

        $this->assertSame('100.00', $methods['product'][0]['amount']);
        $this->assertSame('200.00', $methods['membership'][0]['amount']);
        $this->assertSame('150.00', $methods['visit'][0]['amount']);
        $page = $this->reporting->transactions('product', ['status' => 'berhasil', 'search' => 'SLS-REPORT-METHOD', 'per_page' => 10]);
        $this->assertSame(1, $page->total());
        $this->assertSame('SLS-REPORT-METHOD', $page->items()[0]->code);
        foreach ([10, 20, 50, 100] as $perPage) {
            $this->assertSame($perPage, $this->reporting->transactions('product', ['per_page' => $perPage])->perPage());
        }
        $this->assertSame(0, $this->reporting->transactions('membership', ['status' => 'berhasil', 'search' => 'nonexistent'])->total());
        $this->assertGreaterThanOrEqual(1, $this->reporting->transactions('visit', ['status' => 'berhasil'])->total());
    }

    private function sale(string $code, Produk $product, int $quantity, string $subtotal, ?string $hpp, string $status, ?string $paidAt, string $method): Penjualan
    {
        $sale = Penjualan::create(['id_pengguna' => DB::table('pengguna')->where('username', 'kasir1')->value('id_pengguna'), 'kode_penjualan' => $code, 'tanggal_penjualan' => '2026-11-01 08:00:00', 'total_harga' => $subtotal, 'metode_pembayaran' => $method, 'status_pembayaran' => $status, 'waktu_pembayaran_berhasil' => $paidAt]);
        DetailPenjualan::create(['id_penjualan' => $sale->id_penjualan, 'id_produk' => $product->id_produk, 'jumlah' => $quantity, 'harga_jual_satuan' => (float) $subtotal / $quantity, 'hpp_satuan' => $hpp, 'subtotal' => $subtotal]);

        return $sale;
    }

    private function membershipPayment(string $paidAt, int $amount, string $method): PembayaranMembership
    {
        $member = DB::table('members')->first();
        $membership = Membership::where('id_member', $member->id_member)->first();
        if (! $membership) {
            $package = PaketMembership::firstOrFail();
            $membership = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => '2026-11-01', 'tanggal_berakhir' => '2026-12-01', 'status_membership' => 'aktif']);
        }

        return PembayaranMembership::create(['id_membership' => $membership->id_membership, 'id_pengguna' => DB::table('pengguna')->where('username', 'kasir1')->value('id_pengguna'), 'kode_pembayaran_membership' => 'PAY-REPORT-'.uniqid(), 'tanggal_pembayaran' => $paidAt, 'jumlah_pembayaran' => $amount, 'metode_pembayaran' => $method, 'status_pembayaran' => 'berhasil', 'waktu_pembayaran_berhasil' => $paidAt]);
    }

    private function visit(string $paidAt, int $amount, string $method): Visit
    {
        return Visit::create(['id_pengguna' => DB::table('pengguna')->where('username', 'kasir1')->value('id_pengguna'), 'kode_visit' => 'VIS-REPORT-'.uniqid(), 'tanggal_kunjungan' => $paidAt, 'biaya_masuk' => $amount, 'metode_pembayaran' => $method, 'status_pembayaran' => 'berhasil', 'waktu_pembayaran_berhasil' => $paidAt]);
    }
}
