<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MemberCheckin extends Model
{
    protected $table = 'members_checkins';

    protected $primaryKey = 'id_member_checkins';

    public $timestamps = false;

    protected $fillable = ['id_pengguna', 'id_member', 'id_rfid_cards', 'kode_member_checkins', 'tanggal_checkin'];

    protected function casts(): array
    {
        return ['tanggal_checkin' => 'datetime'];
    }

    public function member()
    {
        return $this->belongsTo(Member::class, 'id_member', 'id_member');
    }

    public function rfidCard()
    {
        return $this->belongsTo(RfidCard::class, 'id_rfid_cards', 'id_rfid_cards');
    }

    public function pengguna()
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }
}
