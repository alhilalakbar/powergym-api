<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PembayaranMembership extends Model
{
    protected $table = 'pembayaran_membership';

    protected $primaryKey = 'id_pembayaran_membership';

    public $timestamps = false;

    protected $fillable = ['id_membership', 'id_pengguna', 'kode_pembayaran_membership', 'tanggal_pembayaran', 'jumlah_pembayaran', 'metode_pembayaran', 'status_pembayaran', 'waktu_pembayaran_berhasil', 'bukti_pembayaran'];

    protected function casts(): array
    {
        return ['tanggal_pembayaran' => 'datetime', 'waktu_pembayaran_berhasil' => 'datetime', 'jumlah_pembayaran' => 'decimal:2'];
    }

    public function membership()
    {
        return $this->belongsTo(Membership::class, 'id_membership', 'id_membership');
    }

    public function pengguna()
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }
}
