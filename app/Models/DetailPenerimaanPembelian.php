<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DetailPenerimaanPembelian extends Model
{
    protected $table = 'detail_penerimaan_pembelian';

    protected $primaryKey = 'id_detail_penerimaan';

    public $timestamps = false;

    protected $fillable = ['id_penerimaan', 'id_detail_pembelian_stok', 'jumlah', 'qty_tersisa'];

    protected function casts(): array
    {
        return ['jumlah' => 'integer', 'qty_tersisa' => 'integer'];
    }

    public function purchaseDetail()
    {
        return $this->belongsTo(DetailPembelianStok::class, 'id_detail_pembelian_stok', 'id_detail_pembelian_stok');
    }
}
