<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Read-only financial reporting queries. Revenue timestamps are stored as
 * WIB wall-clock DATETIME values, so bounds are formatted in WIB and sent to
 * MariaDB without a second timezone conversion.
 */
class ReportingService
{
    private const TIMEZONE = 'Asia/Jakarta';

    private const SUCCESS = 'berhasil';

    /** @return array<string, mixed> */
    public function summary(?string $start = null, ?string $end = null): array
    {
        [$from, $to] = $this->bounds($start, $end);
        $sales = $this->successfulSales($from, $to)->get();
        $memberships = $this->successfulMemberships($from, $to)->get();
        $visits = $this->successfulVisits($from, $to)->get();
        $saleDetails = $this->saleCostRows($from, $to)->get();

        $hpp = $this->costSummary($saleDetails);
        $productRevenue = $sales->sum('amount');
        $membershipRevenue = $memberships->sum('amount');
        $visitRevenue = $visits->sum('amount');

        return [
            'period' => ['start' => $start, 'end' => $end, 'timezone' => self::TIMEZONE],
            'total_revenue' => $this->money($productRevenue + $membershipRevenue + $visitRevenue),
            'product_revenue' => $this->money($productRevenue),
            'membership_revenue' => $this->money($membershipRevenue),
            'visit_revenue' => $this->money($visitRevenue),
            'total_hpp' => $hpp['complete'] ? $this->money($hpp['total']) : null,
            'product_profit' => $hpp['complete']
                ? $this->money($productRevenue - $hpp['total'])
                : null,
            'hpp_complete' => $hpp['complete'],
            'hpp_status' => $hpp['complete'] ? 'lengkap' : 'tidak_lengkap',
            'successful_sales_with_null_hpp' => $hpp['incomplete_sales'],
            'transaction_counts' => $this->transactionCounts($from, $to),
            'members_with_payment' => $memberships->pluck('member_id')->unique()->count(),
            'non_member_visits' => $visits->count(),
            'product_units_sold' => (int) $saleDetails->sum('quantity'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function revenueTrend(string $period, string $start, string $end): array
    {
        [$from, $to, $startDate, $endDate] = $this->bounds($start, $end, true);
        $period = strtolower($period);
        $days = $startDate->diffInDays($endDate) + 1;
        $unit = match ($period) {
            'daily', 'harian' => 'hour',
            'monthly', 'bulanan' => 'day',
            'yearly', 'tahunan' => 'month',
            'custom' => $days <= 31 ? 'day' : ($days <= 90 ? 'week' : 'month'),
            default => throw new InvalidArgumentException('Periode tren tidak valid.'),
        };

        $rows = collect([
            $this->successfulSales($from, $to)->get()->map(fn ($row) => $this->trendRow($row->paid_at, $row->amount, 'product')),
            $this->successfulMemberships($from, $to)->get()->map(fn ($row) => $this->trendRow($row->paid_at, $row->amount, 'membership')),
            $this->successfulVisits($from, $to)->get()->map(fn ($row) => $this->trendRow($row->paid_at, $row->amount, 'visit')),
        ])->flatten(1);

        $groups = $rows->groupBy(fn ($row) => $this->bucket($row['paid_at'], $unit));
        $result = [];
        foreach ($groups->sortKeys() as $bucket => $items) {
            $product = $items->where('category', 'product')->sum('amount');
            $membership = $items->where('category', 'membership')->sum('amount');
            $visit = $items->where('category', 'visit')->sum('amount');
            $result[] = [
                'period' => $bucket,
                'product_revenue' => $this->money($product),
                'membership_revenue' => $this->money($membership),
                'visit_revenue' => $this->money($visit),
                'total_revenue' => $this->money($product + $membership + $visit),
            ];
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function comparison(string $period, string $start, string $end): array
    {
        [$startDate, $endDate] = $this->dateRange($start, $end);
        [$previousStart, $previousEnd] = $this->previousRange(strtolower($period), $startDate, $endDate);
        $current = $this->summary($startDate->toDateString(), $endDate->toDateString());
        $previous = $this->summary($previousStart->toDateString(), $previousEnd->toDateString());
        $currentValue = (float) $current['total_revenue'];
        $previousValue = (float) $previous['total_revenue'];

        return [
            'period' => strtolower($period),
            'current' => $this->money($currentValue),
            'previous' => $this->money($previousValue),
            'difference' => $this->money($currentValue - $previousValue),
            'percentage_change' => $previousValue == 0.0 ? null : round(($currentValue - $previousValue) / $previousValue * 100, 2),
            'direction' => $currentValue === $previousValue ? 'tetap' : ($currentValue > $previousValue ? 'naik' : 'turun'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function productAnalysis(?string $start = null, ?string $end = null, string|int $limit = 'all', ?int $page = null, int $perPage = 20): array|LengthAwarePaginator
    {
        [$from, $to] = $this->bounds($start, $end);
        $products = DB::table('produk as p')->where('p.status_produk', 'aktif')->get();
        $rows = $this->saleCostRows($from, $to)->get()->groupBy('product_id');
        $result = $products->map(function ($product) use ($rows): array {
            $items = $rows->get($product->id_produk, collect());
            $revenue = $items->sum(fn ($row) => (float) $row->subtotal);
            $hasNull = $items->contains(fn ($row) => $row->hpp_satuan === null);
            $hpp = $items->sum(fn ($row) => $row->hpp_satuan === null ? 0 : (float) $row->quantity * (float) $row->hpp_satuan);

            return [
                'id_produk' => $product->id_produk,
                'kode_produk' => $product->kode_produk,
                'nama_produk' => $product->nama_produk,
                'units_sold' => (int) $items->sum('quantity'),
                'revenue' => $this->money($revenue),
                'hpp' => $hasNull ? null : $this->money($hpp),
                'hpp_complete' => ! $hasNull,
                'profit' => $hasNull ? null : $this->money($revenue - $hpp),
            ];
        })->sortByDesc(fn (array $row): float => (float) $row['revenue'])->values();

        if ($page !== null) {
            $total = $result->count();
            $items = $result->forPage($page, $perPage)->values()->all();

            return new \Illuminate\Pagination\LengthAwarePaginator(
                $items,
                $total,
                $perPage,
                $page,
                ['path' => request()->url(), 'query' => request()->query()],
            );
        }

        return $limit === 'all' ? $result->all() : $result->take((int) $limit)->values()->all();
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    public function paymentMethodAnalysis(?string $start = null, ?string $end = null): array
    {
        [$from, $to] = $this->bounds($start, $end);
        $sources = [
            'product' => $this->successfulSales($from, $to),
            'membership' => $this->successfulMemberships($from, $to),
            'visit' => $this->successfulVisits($from, $to),
        ];
        $result = [];
        foreach ($sources as $category => $query) {
            $rows = $query->get()->groupBy('method');
            $total = $rows->flatten(1)->sum('amount');
            $result[$category] = $rows->map(function (Collection $items) use ($total): array {
                $amount = $items->sum('amount');

                return ['method' => $items->first()->method, 'successful_transactions' => $items->count(), 'amount' => $this->money($amount), 'percentage' => $total == 0 ? null : round($amount / $total * 100, 2)];
            })->values()->all();
        }

        return $result;
    }

    public function transactions(string $category, array $filters = []): LengthAwarePaginator
    {
        $query = match ($category) {
            'product', 'sales', 'penjualan' => DB::table('penjualan as s')->select('s.id_penjualan as id', 's.kode_penjualan as code', 's.total_harga as amount', 's.metode_pembayaran as method', 's.status_pembayaran as status', 's.waktu_pembayaran_berhasil as paid_at')->when(isset($filters['search']), fn ($q) => $q->where('s.kode_penjualan', 'like', '%'.$filters['search'].'%')),
            'membership', 'pembayaran_membership' => DB::table('pembayaran_membership as p')->join('membership as m', 'm.id_membership', '=', 'p.id_membership')->join('members as member', 'member.id_member', '=', 'm.id_member')->select('p.id_pembayaran_membership as id', 'p.kode_pembayaran_membership as code', 'p.jumlah_pembayaran as amount', 'p.metode_pembayaran as method', 'p.status_pembayaran as status', 'p.waktu_pembayaran_berhasil as paid_at', 'member.kode_member', 'member.nama_member')->when(isset($filters['search']), fn ($q) => $q->where(function ($search) use ($filters) {
                $term = '%'.$filters['search'].'%';
                $search->where('p.kode_pembayaran_membership', 'like', $term)->orWhere('member.kode_member', 'like', $term)->orWhere('member.nama_member', 'like', $term);
            })),
            'visit', 'visits' => DB::table('visits as v')->select('v.id_visit as id', 'v.kode_visit as code', 'v.biaya_masuk as amount', 'v.metode_pembayaran as method', 'v.status_pembayaran as status', 'v.waktu_pembayaran_berhasil as paid_at')->when(isset($filters['search']), fn ($q) => $q->where('v.kode_visit', 'like', '%'.$filters['search'].'%')),
            default => throw new InvalidArgumentException('Kategori transaksi tidak valid.'),
        };
        if (isset($filters['start'], $filters['end'])) {
            $paidColumn = match ($category) {
                'product', 'sales', 'penjualan' => 's.waktu_pembayaran_berhasil',
                'membership', 'pembayaran_membership' => 'p.waktu_pembayaran_berhasil',
                'visit', 'visits' => 'v.waktu_pembayaran_berhasil',
            };
            $from = CarbonImmutable::parse($filters['start'], self::TIMEZONE)->startOfDay()->format('Y-m-d H:i:s');
            $to = CarbonImmutable::parse($filters['end'], self::TIMEZONE)->endOfDay()->format('Y-m-d H:i:s');
            $query->whereBetween($paidColumn, [$from, $to]);
        }
        if (($filters['status'] ?? 'semua') !== 'semua') {
            $statusColumn = match ($category) {
                'product', 'sales', 'penjualan' => 's.status_pembayaran',
                'membership', 'pembayaran_membership' => 'p.status_pembayaran',
                'visit', 'visits' => 'v.status_pembayaran',
            };
            $query->where($statusColumn, $filters['status']);
        }

        return $query->orderByRaw('paid_at IS NULL')->orderByDesc('paid_at')->orderByDesc('id')->paginate($this->perPage($filters['per_page'] ?? 20));
    }

    /** @return array<string, mixed> */
    public function exportData(?string $start, ?string $end, string $category = 'all', array $sections = []): array
    {
        $sections = $sections === [] ? ['summary', 'trend', 'comparison', 'products', 'payment_methods', 'transactions'] : $sections;
        $data = ['period' => ['start' => $start, 'end' => $end, 'timezone' => self::TIMEZONE], 'category' => $category];
        if (in_array('summary', $sections, true)) {
            $data['summary'] = $this->summary($start, $end);
        }
        if ($start !== null && $end !== null && in_array('trend', $sections, true)) {
            $data['trend'] = $this->revenueTrend('custom', $start, $end);
        }
        if ($start !== null && $end !== null && in_array('comparison', $sections, true)) {
            $data['comparison'] = $this->comparison('custom', $start, $end);
        }
        if (in_array('products', $sections, true)) {
            $data['products'] = in_array($category, ['all', 'sales'], true) ? $this->productAnalysis($start, $end, 'all') : [];
        }
        if (in_array('payment_methods', $sections, true)) {
            $methods = $this->paymentMethodAnalysis($start, $end);
            $data['payment_methods'] = $category === 'all' ? $methods : [$category === 'sales' ? 'product' : ($category === 'membership' ? 'membership' : 'visit') => $methods[$category === 'sales' ? 'product' : ($category === 'membership' ? 'membership' : 'visit')]];
        }
        if ($category !== 'all' && isset($data['summary'])) {
            $keep = $category === 'sales' ? 'product' : ($category === 'membership' ? 'membership' : 'visit');
            foreach (['product', 'membership', 'visit'] as $key) {
                if ($key !== $keep) {
                    $data['summary'][$key.'_revenue'] = '0.00';
                }
            }
            $data['summary']['total_revenue'] = $data['summary'][$keep.'_revenue'];
        }
        if (in_array('transactions', $sections, true)) {
            $categories = $category === 'all' ? ['sales', 'membership', 'visits'] : [$category];
            $data['transactions'] = [];
            foreach ($categories as $transactionCategory) {
                $data['transactions'][$transactionCategory] = $this->exportTransactions($transactionCategory, $start, $end);
            }
        }

        return $data;
    }

    /** @return array<int, object> */
    private function exportTransactions(string $category, ?string $start, ?string $end): array
    {
        $filters = ['per_page' => 100, 'page' => 1];
        if ($start !== null && $end !== null) {
            [$filters['start'], $filters['end']] = array_slice($this->boundsWithDates($start, $end), 0, 2);
        }
        $rows = [];
        do {
            $paginator = $this->transactions($category, $filters);
            $rows = [...$rows, ...$paginator->items()];
            $filters['page']++;
        } while ($filters['page'] <= $paginator->lastPage());

        return $rows;
    }

    private function successfulSales(?string $from, ?string $to): Builder
    {
        return DB::table('penjualan')->where('status_pembayaran', self::SUCCESS)->whereNotNull('waktu_pembayaran_berhasil')->when($from, fn ($q) => $q->whereBetween('waktu_pembayaran_berhasil', [$from, $to]))->selectRaw('id_penjualan, total_harga as amount, metode_pembayaran as method, waktu_pembayaran_berhasil as paid_at');
    }

    private function successfulMemberships(?string $from, ?string $to): Builder
    {
        return DB::table('pembayaran_membership as p')->join('membership as m', 'm.id_membership', '=', 'p.id_membership')->where('p.status_pembayaran', self::SUCCESS)->whereNotNull('p.waktu_pembayaran_berhasil')->when($from, fn ($q) => $q->whereBetween('p.waktu_pembayaran_berhasil', [$from, $to]))->selectRaw('p.id_pembayaran_membership, p.id_membership as membership_id, m.id_member as member_id, p.jumlah_pembayaran as amount, p.metode_pembayaran as method, p.waktu_pembayaran_berhasil as paid_at');
    }

    private function successfulVisits(?string $from, ?string $to): Builder
    {
        return DB::table('visits')->where('status_pembayaran', self::SUCCESS)->whereNotNull('waktu_pembayaran_berhasil')->when($from, fn ($q) => $q->whereBetween('waktu_pembayaran_berhasil', [$from, $to]))->selectRaw('id_visit, biaya_masuk as amount, metode_pembayaran as method, waktu_pembayaran_berhasil as paid_at');
    }

    private function saleCostRows(?string $from, ?string $to): Builder
    {
        return DB::table('detail_penjualan as d')->join('penjualan as s', 's.id_penjualan', '=', 'd.id_penjualan')->where('s.status_pembayaran', self::SUCCESS)->whereNotNull('s.waktu_pembayaran_berhasil')->when($from, fn ($q) => $q->whereBetween('s.waktu_pembayaran_berhasil', [$from, $to]))->select('d.id_produk as product_id', 'd.jumlah as quantity', 'd.subtotal', 'd.hpp_satuan', 's.id_penjualan');
    }

    private function transactionCounts(?string $from, ?string $to): array
    {
        $result = [];
        foreach (['penjualan', 'pembayaran_membership', 'visits'] as $table) {
            $result[$table] = DB::table($table)->when($from, fn ($q) => $q->whereBetween('waktu_pembayaran_berhasil', [$from, $to]))->select('status_pembayaran')->get()->countBy('status_pembayaran')->all();
        }

        return $result;
    }

    private function costSummary(Collection $rows): array
    {
        $incomplete = $rows->whereNull('hpp_satuan')->pluck('id_penjualan')->unique()->values();

        return ['total' => $rows->sum(fn ($row) => $row->hpp_satuan === null ? 0 : (float) $row->quantity * (float) $row->hpp_satuan), 'complete' => $incomplete->isEmpty(), 'incomplete_sales' => $incomplete->all()];
    }

    private function bounds(?string $start, ?string $end, bool $required = false): array
    {
        if (! $start && ! $end && ! $required) {
            return [null, null];
        }
        [$from, $to, $startDate, $endDate] = $this->boundsWithDates($start, $end);

        return $required ? [$from, $to, $startDate, $endDate] : [$from, $to];
    }

    private function dateRange(string $start, string $end): array
    {
        [, , $startDate, $endDate] = $this->boundsWithDates($start, $end);

        return [$startDate, $endDate];
    }

    private function boundsWithDates(?string $start, ?string $end): array
    {
        if (! $start || ! $end) {
            throw new InvalidArgumentException('Tanggal awal dan akhir wajib diisi bersama.');
        }
        $startDate = $this->parseDate($start)->startOfDay();
        $endDate = $this->parseDate($end)->startOfDay();
        if ($startDate->greaterThan($endDate)) {
            throw new InvalidArgumentException('Tanggal awal tidak boleh melebihi tanggal akhir.');
        }

        return [$startDate->format('Y-m-d H:i:s'), $endDate->endOfDay()->format('Y-m-d H:i:s'), $startDate, $endDate];
    }

    private function parseDate(string $value): CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, self::TIMEZONE);
            $errors = CarbonImmutable::getLastErrors();
            if ($date === false || ($errors !== false && ($errors['warning_count'] || $errors['error_count'])) || $date->format('Y-m-d') !== $value) {
                throw new InvalidArgumentException('Format tanggal harus YYYY-MM-DD.');
            }

            return $date;
        } catch (\Throwable) {
            throw new InvalidArgumentException('Format tanggal harus YYYY-MM-DD.');
        }
    }

    private function previousRange(string $period, CarbonImmutable $start, CarbonImmutable $end): array
    {
        return match ($period) {
            'daily', 'harian' => [$start->subDay(), $start->subDay()],
            'monthly', 'bulanan' => [$start->subMonthNoOverflow()->startOfMonth(), $start->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            'yearly', 'tahunan' => [$start->subYear()->startOfYear(), $start->subYear()->endOfYear()->startOfDay()],
            'custom' => [$start->subDays($start->diffInDays($end) + 1), $start->subDay()],
            default => throw new InvalidArgumentException('Periode perbandingan tidak valid.'),
        };
    }

    private function trendRow(string $paidAt, mixed $amount, string $category): array
    {
        return ['paid_at' => $paidAt, 'amount' => (float) $amount, 'category' => $category];
    }

    private function bucket(string $value, string $unit): string
    {
        $date = CarbonImmutable::parse($value, self::TIMEZONE);

        return match ($unit) {
            'hour' => $date->format('Y-m-d H:00:00'), 'day' => $date->format('Y-m-d'), 'month' => $date->format('Y-m'), 'week' => $date->startOfWeek()->format('Y-m-d'), default => throw new InvalidArgumentException('Unit tren tidak valid.')
        };
    }

    private function money(float|int $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function perPage(mixed $value): int
    {
        $value = (int) $value;

        return in_array($value, [10, 20, 50, 100], true) ? $value : 20;
    }
}
