<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RfidCard extends Model
{
    protected $table = 'rfid_cards';

    protected $primaryKey = 'id_rfid_cards';

    public $timestamps = false;

    protected $fillable = ['id_member', 'uuid_kartu', 'tanggal_terbit', 'status_kartu', 'tanggal_dinonaktifkan', 'alasan_nonaktif'];

    protected function casts(): array
    {
        return ['tanggal_terbit' => 'datetime', 'tanggal_dinonaktifkan' => 'datetime'];
    }

    public function member()
    {
        return $this->belongsTo(Member::class, 'id_member', 'id_member');
    }

    public function checkins()
    {
        return $this->hasMany(MemberCheckin::class, 'id_rfid_cards', 'id_rfid_cards');
    }
}
