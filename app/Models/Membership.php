<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Membership extends Model
{
    protected $table = 'membership';

    protected $primaryKey = 'id_membership';

    public $timestamps = false;

    protected $fillable = ['id_member', 'id_paket_membership', 'harga_paket_snapshot', 'durasi_paket_snapshot', 'tanggal_mulai', 'tanggal_berakhir', 'status_membership'];

    protected function casts(): array
    {
        return ['tanggal_mulai' => 'date:Y-m-d', 'tanggal_berakhir' => 'date:Y-m-d', 'harga_paket_snapshot' => 'decimal:2', 'durasi_paket_snapshot' => 'integer'];
    }

    public function member()
    {
        return $this->belongsTo(Member::class, 'id_member', 'id_member');
    }

    public function paket()
    {
        return $this->belongsTo(PaketMembership::class, 'id_paket_membership', 'id_paket_membership');
    }

    public function pembayaran()
    {
        return $this->hasOne(PembayaranMembership::class, 'id_membership', 'id_membership');
    }
}
