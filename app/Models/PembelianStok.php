<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PembelianStok extends Model
{
    protected $table = 'pembelian_stok';

    protected $primaryKey = 'id_pembelian_stok';

    public $timestamps = false;

    protected $fillable = ['id_permintaan', 'id_supplier_produk', 'id_pengguna', 'kode_pembelian', 'tanggal_pembelian', 'metode_pembayaran', 'status_pembayaran', 'total_harga', 'bukti_pembayaran', 'bukti_nota', 'status_penerimaan', 'status_pembelian', 'tanggal_pelunasan', 'id_pelunas', 'tanggal_pembatalan', 'id_pembatal', 'alasan_pembatalan'];

    protected function casts(): array
    {
        return ['tanggal_pembelian' => 'datetime', 'tanggal_pelunasan' => 'datetime', 'total_harga' => 'decimal:2'];
    }

    public function request()
    {
        return $this->belongsTo(PermintaanPembelian::class, 'id_permintaan', 'id_permintaan');
    }

    public function supplier()
    {
        return $this->belongsTo(SupplierProduk::class, 'id_supplier_produk', 'id_supplier_produk');
    }

    public function details()
    {
        return $this->hasMany(DetailPembelianStok::class, 'id_pembelian_stok', 'id_pembelian_stok');
    }

    public function receipts()
    {
        return $this->hasMany(PenerimaanPembelian::class, 'id_pembelian_stok', 'id_pembelian_stok');
    }

    public function cancelledBy()
    {
        return $this->belongsTo(Pengguna::class, 'id_pembatal', 'id_pengguna');
    }

    public function paidBy()
    {
        return $this->belongsTo(Pengguna::class, 'id_pelunas', 'id_pengguna');
    }
}
