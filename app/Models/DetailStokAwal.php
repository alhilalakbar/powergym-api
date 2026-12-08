<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DetailStokAwal extends Model
{
    protected $table = 'detail_stok_awal';

    protected $primaryKey = 'id_detail_stok_awal';

    public $timestamps = false;

    protected $fillable = ['id_stok_awal', 'id_produk', 'jumlah', 'harga_perolehan_satuan', 'subtotal', 'qty_tersisa'];

    protected function casts(): array
    {
        return ['jumlah' => 'integer', 'harga_perolehan_satuan' => 'decimal:2', 'subtotal' => 'decimal:2', 'qty_tersisa' => 'integer'];
    }

    public function produk()
    {
        return $this->belongsTo(Produk::class, 'id_produk', 'id_produk');
    }
}
