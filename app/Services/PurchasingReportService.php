<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use App\Models\PembelianStok;

class PurchasingReportService
{
    private const TIMEZONE = 'Asia/Jakarta';

    public function list(array $filters): LengthAwarePaginator
    {
        $query = PembelianStok::query()->with(['details.produk', 'supplier', 'request']);
        $this->applyFilters($query, $filters);
        return $query->latest('id_pembelian_stok')
            ->paginate(min(max((int) ($filters['per_page'] ?? 20), 1), 100))
            ->withQueryString();
    }

    public function detail(PembelianStok $purchase): PembelianStok
    {
        return $purchase->load([
            'details.produk',
            'details.receipts',
            'supplier',
            'request',
            'receipts.details.purchaseDetail',
        ]);
    }

    public function exportRows(array $filters): array
    {
        $filters['per_page'] = 100;
        $filters['page'] = 1;
        $rows = [];
        do {
            $page = $this->list($filters);
            foreach ($page->items() as $purchase) {
                $rows[] = [
                    'kode_pembelian' => $purchase->kode_pembelian,
                    'tanggal_pembelian' => $purchase->tanggal_pembelian?->format('Y-m-d H:i:s'),
                    'supplier' => $purchase->supplier?->nama_supplier ?? '',
                    'total_harga' => (string) $purchase->total_harga,
                    'status_pembayaran' => $purchase->status_pembayaran,
                    'status_penerimaan' => $purchase->status_penerimaan,
                    'status_pembelian' => $purchase->status_pembelian,
                ];
            }
            $filters['page']++;
        } while ($filters['page'] <= $page->lastPage());
        return $rows;
    }

    private function applyFilters($query, array $filters): void
    {
        foreach (['status_penerimaan', 'status_pembayaran', 'status_pembelian', 'id_supplier_produk', 'id_permintaan'] as $field) {
            if (array_key_exists($field, $filters)) $query->where($field, $filters[$field]);
        }
        if (!empty($filters['search'])) $query->where('kode_pembelian', 'like', '%'.$filters['search'].'%');
        if (!empty($filters['date_from']) || !empty($filters['date_to'])) {
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $filters['date_from'] ?? $filters['date_to'], self::TIMEZONE)->startOfDay();
            $to = CarbonImmutable::createFromFormat('!Y-m-d', $filters['date_to'] ?? $filters['date_from'], self::TIMEZONE)->endOfDay();
            $query->whereBetween('tanggal_pembelian', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')]);
        }
    }
}
