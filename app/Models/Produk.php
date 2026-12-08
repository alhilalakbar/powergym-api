<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Produk extends Model
{
    protected $table = 'produk';

    protected $primaryKey = 'id_produk';

    public $timestamps = false;

    protected $fillable = ['id_kategori_produk', 'kode_produk', 'nama_produk', 'harga', 'stok', 'stok_minimum', 'stok_maksimum', 'status_produk'];

    protected function casts(): array
    {
        return ['harga' => 'decimal:2', 'stok' => 'integer', 'stok_minimum' => 'integer', 'stok_maksimum' => 'integer'];
    }

    public function kategori()
    {
        return $this->belongsTo(KategoriProduk::class, 'id_kategori_produk', 'id_kategori_produk');
    }

    public function receiptBatches()
    {
        return $this->hasManyThrough(DetailPenerimaanPembelian::class, DetailPembelianStok::class, 'id_produk', 'id_detail_pembelian_stok', 'id_produk', 'id_detail_pembelian_stok');
    }

    public function saleDetails()
    {
        return $this->hasMany(DetailPenjualan::class, 'id_produk', 'id_produk');
    }
}
