<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Member extends Model
{
    protected $table = 'members';

    protected $primaryKey = 'id_member';

    public $timestamps = false;

    protected $fillable = ['kode_member', 'nama_member', 'tanggal_daftar', 'status_member'];

    protected function casts(): array
    {
        return ['tanggal_daftar' => 'date:Y-m-d'];
    }

    public function memberships()
    {
        return $this->hasMany(Membership::class, 'id_member', 'id_member');
    }

    public function rfidCards()
    {
        return $this->hasMany(RfidCard::class, 'id_member', 'id_member');
    }

    public function checkins()
    {
        return $this->hasMany(MemberCheckin::class, 'id_member', 'id_member');
    }
}
