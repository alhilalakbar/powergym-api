<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    private const TIMEZONE = 'Asia/Jakarta';

    public function __construct(private ReportingService $reporting) {}

    /** @return array<string, mixed> */
    public function forRole(string $role, string $period = 'today', ?string $start = null, ?string $end = null): array
    {
        $range = $this->rangeFor($role, $period, $start, $end);
        $kpis = match ($role) {
            'Owner' => $this->ownerKpis($range['start'], $range['end']),
            'Admin' => $this->adminKpis(),
            'Kasir' => $this->kasirKpis($range['start_at'], $range['end_at']),
            default => [],
        };

        return ['role' => $role, 'period' => $range['period'], 'kpis' => $kpis, 'alerts' => $this->alerts($role, $kpis)];
    }

    private function ownerKpis(string $start, string $end): array
    {
        $summary = $this->reporting->summary($start, $end);
        $purchaseKpis = $this->purchaseKpis($start, $end);
        $today = CarbonImmutable::now(self::TIMEZONE)->toDateString();
        $activeMembers = DB::table('members')->where('status_member', 'aktif');
        $currentMembershipMembers = (clone $activeMembers)
            ->join('membership', 'membership.id_member', '=', 'members.id_member')
            ->where('membership.status_membership', 'aktif')
            ->whereDate('membership.tanggal_mulai', '<=', $today)
            ->whereDate('membership.tanggal_berakhir', '>=', $today)
            ->distinct('members.id_member')
            ->count('members.id_member');
        $expiredMembershipMembers = (clone $activeMembers)
            ->whereExists(fn ($query) => $query->select(DB::raw(1))
                ->from('membership as history')
                ->whereColumn('history.id_member', 'members.id_member'))
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                ->from('membership as current')
                ->whereColumn('current.id_member', 'members.id_member')
                ->where('current.status_membership', 'aktif')
                ->whereDate('current.tanggal_mulai', '<=', $today)
                ->whereDate('current.tanggal_berakhir', '>=', $today))
            ->count('members.id_member');
        $products = DB::table('produk');
        $activeProducts = (clone $products)->where('status_produk', 'aktif');
        $productTransactions = DB::table('penjualan')
            ->whereBetween('tanggal_penjualan', [$start.' 00:00:00', $end.' 23:59:59'])
            ->count();
        $checkins = DB::table('members_checkins')
            ->whereBetween('tanggal_checkin', [$start.' 00:00:00', $end.' 23:59:59'])
            ->count();
        $newMembers = DB::table('members')
            ->whereBetween('tanggal_daftar', [$start, $end])
            ->count();
        $nonMemberVisits = DB::table('visits')
            ->whereBetween('tanggal_kunjungan', [$start.' 00:00:00', $end.' 23:59:59'])
            ->count();

        return [
            'total_revenue' => $summary['total_revenue'],
            'product_revenue' => $summary['product_revenue'],
            'membership_revenue' => $summary['membership_revenue'],
            'visit_revenue' => $summary['visit_revenue'],
            'total_hpp' => $summary['total_hpp'],
            'product_profit' => $summary['product_profit'],
            'hpp_complete' => $summary['hpp_complete'],
            'pending_purchase_requests' => DB::table('permintaan_pembelian')->where('status_permintaan', 'pending')->count(),
            'inventory_asset_value' => $this->inventoryAssetValue(),
            'purchase_expense' => $purchaseKpis['purchase_expense'],
            'purchase_total_value' => $purchaseKpis['purchase_total_value'],
            'purchase_outstanding' => $purchaseKpis['purchase_outstanding'],
            'total_registered_members' => (clone $activeMembers)->count(),
            'valid_memberships' => $currentMembershipMembers,
            'expired_memberships' => $expiredMembershipMembers,
            'total_registered_products' => (clone $products)->count(),
            'total_active_products' => (clone $activeProducts)->count(),
            'low_stock_products' => (clone $activeProducts)
                ->where('stok', '>', 0)
                ->whereColumn('stok', '<', 'stok_minimum')
                ->count(),
            'out_of_stock_products' => (clone $activeProducts)->where('stok', 0)->count(),
            'total_stock_units' => (int) (clone $activeProducts)->sum('stok'),
            'product_transactions' => $productTransactions,
            'active_members' => (clone $activeMembers)->count(),
            'today_checkins' => $checkins,
            'new_members' => $newMembers,
            'today_visits' => $nonMemberVisits,
        ];
    }

    /**
     * Purchase value uses the order date; cash outflow uses the settlement
     * date. Outstanding payables are deliberately a current snapshot and do
     * not inherit the dashboard period.
     *
     * @return array<string, mixed>
     */
    private function purchaseKpis(string $start, string $end): array
    {
        $purchaseTotal = DB::table('pembelian_stok')
            ->where('status_pembelian', 'dipesan')
            ->whereBetween('tanggal_pembelian', [$start.' 00:00:00', $end.' 23:59:59'])
            ->sum('total_harga');

        $purchaseExpense = DB::table('pembelian_stok')
            ->where('status_pembelian', 'dipesan')
            ->where('status_pembayaran', 'lunas')
            ->whereNotNull('tanggal_pelunasan')
            ->whereBetween('tanggal_pelunasan', [$start.' 00:00:00', $end.' 23:59:59'])
            ->sum('total_harga');

        $purchaseOutstanding = DB::table('pembelian_stok')
            ->where('status_pembelian', 'dipesan')
            ->where('status_pembayaran', 'belum_lunas')
            ->sum('total_harga');

        return [
            'purchase_total_value' => $this->money((float) $purchaseTotal),
            'purchase_expense' => [
                'available' => true,
                'amount' => $this->money((float) $purchaseExpense),
                'label' => 'Pengeluaran pembelian',
            ],
            'purchase_outstanding' => $this->money((float) $purchaseOutstanding),
        ];
    }

    private function adminKpis(): array
    {
        $activeProducts = DB::table('produk')->where('status_produk', 'aktif');

        return [
            'low_stock_products' => (clone $activeProducts)->whereColumn('stok', '<', 'stok_minimum')->count(),
            'pending_purchase_requests' => DB::table('permintaan_pembelian')->where('status_permintaan', 'pending')->count(),
            'approved_purchase_requests' => DB::table('permintaan_pembelian')->where('status_permintaan', 'disetujui')->count(),
            'rejected_purchase_requests' => DB::table('permintaan_pembelian')->where('status_permintaan', 'ditolak')->count(),
            'total_active_products' => (clone $activeProducts)->count(),
            'total_stock_units' => (int) (clone $activeProducts)->sum('stok'),
        ];
    }

    private function kasirKpis(string $start, string $end): array
    {
        $visitCounts = DB::table('visits')->whereBetween('tanggal_kunjungan', [$start, $end])
            ->select('status_pembayaran', DB::raw('COUNT(*) AS total'))->groupBy('status_pembayaran')
            ->pluck('total', 'status_pembayaran');
        $sales = DB::table('penjualan')->whereBetween('tanggal_penjualan', [$start, $end]);
        $payments = DB::table('pembayaran_membership')->whereBetween('tanggal_pembayaran', [$start, $end]);

        return [
            'active_members' => DB::table('members')->where('status_member', 'aktif')->count(),
            'today_checkins' => DB::table('members_checkins')->whereBetween('tanggal_checkin', [$start, $end])->count(),
            'visits' => [
                'total_visits' => (int) $visitCounts->sum(),
                'successful_visits' => (int) ($visitCounts['berhasil'] ?? 0),
                'pending_visits' => (int) ($visitCounts['pending'] ?? 0),
                'cancelled_visits' => (int) ($visitCounts['dibatalkan'] ?? 0),
            ],
            'sales' => [
                'successful_count' => (clone $sales)->where('status_pembayaran', 'berhasil')->count(),
                'successful_amount' => $this->money((clone $sales)->where('status_pembayaran', 'berhasil')->sum('total_harga')),
                'pending_count' => (clone $sales)->where('status_pembayaran', 'pending')->count(),
                'cancelled_count' => (clone $sales)->where('status_pembayaran', 'dibatalkan')->count(),
            ],
            'membership_payments' => [
                'successful_count' => (clone $payments)->where('status_pembayaran', 'berhasil')->count(),
                'successful_amount' => $this->money((clone $payments)->where('status_pembayaran', 'berhasil')->sum('jumlah_pembayaran')),
                'pending_count' => (clone $payments)->where('status_pembayaran', 'pending')->count(),
                'cancelled_count' => (clone $payments)->where('status_pembayaran', 'dibatalkan')->count(),
            ],
        ];
    }

    private function inventoryAssetValue(): string
    {
        $opening = DB::table('detail_stok_awal')->join('stok_awal', 'stok_awal.id_stok_awal', '=', 'detail_stok_awal.id_stok_awal')->where('stok_awal.status_stok_awal', 'posted')->where('qty_tersisa', '>', 0)
            ->selectRaw('COALESCE(SUM(qty_tersisa * harga_perolehan_satuan), 0) AS value')->value('value');
        $receipts = DB::table('detail_penerimaan_pembelian AS receipt_detail')
            ->join('detail_pembelian_stok AS purchase_detail', 'purchase_detail.id_detail_pembelian_stok', '=', 'receipt_detail.id_detail_pembelian_stok')
            ->where('receipt_detail.qty_tersisa', '>', 0)
            ->selectRaw('COALESCE(SUM(receipt_detail.qty_tersisa * purchase_detail.harga_beli_satuan), 0) AS value')->value('value');

        return $this->money((float) $opening + (float) $receipts);
    }

    private function rangeFor(string $role, string $period, ?string $start, ?string $end): array
    {
        $now = CarbonImmutable::now(self::TIMEZONE);
        if ($role !== 'Owner') $period = 'today';

        [$from, $to] = match ($period) {
            'last_7_days' => [$now->subDays(6)->startOfDay(), $now->endOfDay()],
            'current_month' => [$now->startOfMonth(), $now->endOfDay()],
            'custom' => [CarbonImmutable::createFromFormat('!Y-m-d', $start, self::TIMEZONE)->startOfDay(), CarbonImmutable::createFromFormat('!Y-m-d', $end, self::TIMEZONE)->endOfDay()],
            default => [$now->startOfDay(), $now->endOfDay()],
        };

        return ['start' => $from->toDateString(), 'end' => $to->toDateString(), 'start_at' => $from->format('Y-m-d H:i:s'), 'end_at' => $to->format('Y-m-d H:i:s'), 'period' => [
            'type' => $period, 'start' => $from->toDateString(), 'end' => $to->toDateString(), 'timezone' => self::TIMEZONE,
        ]];
    }

    private function alerts(string $role, array $kpis): array
    {
        $alerts = [];
        if ($role === 'Owner') {
            if (($kpis['pending_purchase_requests'] ?? 0) > 0) $alerts[] = ['key' => 'pending_purchase_requests', 'message' => 'Permintaan pembelian menunggu persetujuan.'];
            if (($kpis['hpp_complete'] ?? true) === false) $alerts[] = ['key' => 'hpp_incomplete', 'message' => 'HPP penjualan belum lengkap.'];
        }
        if ($role === 'Admin' && ($kpis['low_stock_products'] ?? 0) > 0) $alerts[] = ['key' => 'low_stock', 'message' => 'Terdapat produk aktif di bawah stok minimum.'];
        return $alerts;
    }

    private function money(float|int $value): string { return number_format((float) $value, 2, '.', ''); }
}
