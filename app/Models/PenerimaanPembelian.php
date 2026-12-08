<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenerimaanPembelian extends Model
{
    protected $table = 'penerimaan_pembelian';

    protected $primaryKey = 'id_penerimaan';

    public $timestamps = false;

    protected $fillable = ['id_pembelian_stok', 'id_penerima', 'kode_penerimaan', 'tanggal_penerimaan', 'catatan'];

    protected function casts(): array
    {
        return ['tanggal_penerimaan' => 'datetime'];
    }

    public function purchase()
    {
        return $this->belongsTo(PembelianStok::class, 'id_pembelian_stok', 'id_pembelian_stok');
    }

    public function details()
    {
        return $this->hasMany(DetailPenerimaanPembelian::class, 'id_penerimaan', 'id_penerimaan');
    }

    public function penerima(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'id_penerima', 'id_pengguna');
    }
}
