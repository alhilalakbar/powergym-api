<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DetailPembelianStok extends Model
{
    protected $table = 'detail_pembelian_stok';

    protected $primaryKey = 'id_detail_pembelian_stok';

    public $timestamps = false;

    protected $fillable = ['id_pembelian_stok', 'id_produk', 'jumlah', 'harga_beli_satuan', 'subtotal'];

    protected function casts(): array
    {
        return ['jumlah' => 'integer', 'harga_beli_satuan' => 'decimal:2', 'subtotal' => 'decimal:2'];
    }

    public function produk()
    {
        return $this->belongsTo(Produk::class, 'id_produk', 'id_produk');
    }

    public function purchase()
    {
        return $this->belongsTo(PembelianStok::class, 'id_pembelian_stok', 'id_pembelian_stok');
    }

    public function receipts()
    {
        return $this->hasMany(DetailPenerimaanPembelian::class, 'id_detail_pembelian_stok', 'id_detail_pembelian_stok');
    }
}
