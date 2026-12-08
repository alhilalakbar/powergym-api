<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StokAwal extends Model
{
    protected $table = 'stok_awal';

    protected $primaryKey = 'id_stok_awal';

    public $timestamps = false;

    protected $fillable = ['id_pengguna', 'kode_stok_awal', 'tanggal_pencatatan', 'catatan', 'status_stok_awal'];

    protected function casts(): array
    {
        return ['tanggal_pencatatan' => 'datetime'];
    }

    public function details()
    {
        return $this->hasMany(DetailStokAwal::class, 'id_stok_awal', 'id_stok_awal');
    }

    public function pengguna()
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }
}
