<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PermintaanPembelian extends Model
{
    protected $table = 'permintaan_pembelian';

    protected $primaryKey = 'id_permintaan';

    public $timestamps = false;

    protected $fillable = ['id_pengaju', 'id_penyetuju', 'kode_permintaan', 'tanggal_permintaan', 'status_permintaan', 'tanggal_persetujuan', 'alasan', 'catatan', 'catatan_persetujuan'];

    protected function casts(): array
    {
        return ['tanggal_permintaan' => 'datetime', 'tanggal_persetujuan' => 'datetime'];
    }

    public function pengaju()
    {
        return $this->belongsTo(Pengguna::class, 'id_pengaju', 'id_pengguna');
    }

    public function penyetuju()
    {
        return $this->belongsTo(Pengguna::class, 'id_penyetuju', 'id_pengguna');
    }

    public function details()
    {
        return $this->hasMany(DetailPermintaanPembelian::class, 'id_permintaan', 'id_permintaan');
    }

    public function purchases()
    {
        return $this->hasMany(PembelianStok::class, 'id_permintaan', 'id_permintaan');
    }
}
