<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Visit extends Model
{
    protected $table = 'visits';

    protected $primaryKey = 'id_visit';

    public $timestamps = false;

    protected $fillable = [
        'id_pengguna',
        'kode_visit',
        'tanggal_kunjungan',
        'biaya_masuk',
        'metode_pembayaran',
        'status_pembayaran',
        'waktu_pembayaran_berhasil',
        'bukti_pembayaran',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_kunjungan' => 'datetime',
            'waktu_pembayaran_berhasil' => 'datetime',
            'biaya_masuk' => 'decimal:2',
        ];
    }

    public function pengguna()
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }
}
