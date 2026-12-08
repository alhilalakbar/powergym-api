<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class InventoryReportService
{
    public function report(array $filters): array
    {
        $products = DB::table('produk as p')->join('kategori_produk as k', 'k.id_kategori_produk', '=', 'p.id_kategori_produk')->where('p.status_produk', 'aktif')->when(! empty($filters['search']), fn ($q) => $q->where(fn ($s) => $s->where('p.kode_produk', 'like', '%'.$filters['search'].'%')->orWhere('p.nama_produk', 'like', '%'.$filters['search'].'%')))->when(isset($filters['id_kategori_produk']), fn ($q) => $q->where('p.id_kategori_produk', $filters['id_kategori_produk']))->select('p.id_produk', 'p.kode_produk', 'p.nama_produk', 'p.stok', 'p.stok_minimum', 'k.nama_kategori')->orderBy('p.nama_produk');
        $page = $products->paginate(in_array((int) ($filters['per_page'] ?? 20), [10, 20, 50, 100], true) ? (int) $filters['per_page'] : 20, ['*'], 'page', $filters['page'] ?? 1);

        return ['summary' => ['total_products' => DB::table('produk')->where('status_produk', 'aktif')->count(), 'total_units' => DB::table('produk')->where('status_produk', 'aktif')->sum('stok'), 'low_stock_products' => DB::table('produk')->where('status_produk', 'aktif')->whereColumn('stok', '<=', 'stok_minimum')->count(), 'out_of_stock_products' => DB::table('produk')->where('status_produk', 'aktif')->where('stok', 0)->count()], 'snapshot' => true, 'data' => $page];
    }
}
