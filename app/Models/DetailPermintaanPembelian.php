<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DetailPermintaanPembelian extends Model
{
    protected $table = 'detail_permintaan_pembelian';

    protected $primaryKey = 'id_detail_permintaan';

    public $timestamps = false;

    protected $fillable = ['id_permintaan', 'id_produk', 'jumlah_diminta', 'jumlah_disetujui', 'catatan'];

    protected function casts(): array
    {
        return ['jumlah_diminta' => 'integer', 'jumlah_disetujui' => 'integer'];
    }

    public function produk()
    {
        return $this->belongsTo(Produk::class, 'id_produk', 'id_produk');
    }
}
