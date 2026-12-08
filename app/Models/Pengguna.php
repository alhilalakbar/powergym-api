<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Pengguna extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $table = 'pengguna';

    protected $primaryKey = 'id_pengguna';

    public $timestamps = false;

    protected $fillable = [
        'id_role',
        'username',
        'password',
        'wajib_ganti_password',
        'nama_lengkap',
        'email',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'wajib_ganti_password' => 'boolean',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'id_role', 'id_role');
    }

    public function sales()
    {
        return $this->hasMany(Penjualan::class, 'id_pengguna', 'id_pengguna');
    }

    public function checkins()
    {
        return $this->hasMany(MemberCheckin::class, 'id_pengguna', 'id_pengguna');
    }

    public function reportExports()
    {
        return $this->hasMany(ReportExport::class, 'id_pengguna', 'id_pengguna');
    }

    public function fcmDeviceTokens()
    {
        return $this->hasMany(FcmDeviceToken::class, 'id_pengguna', 'id_pengguna');
    }
}
