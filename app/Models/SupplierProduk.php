<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierProduk extends Model
{
    protected $table = 'supplier_produk';

    protected $primaryKey = 'id_supplier_produk';

    public $timestamps = false;

    protected $fillable = ['kode_supplier_produk', 'nama_supplier', 'nomor_telepon', 'alamat_supplier', 'status_supplier'];
}
