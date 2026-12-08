<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Penjualan extends Model
{
    protected $table = 'penjualan';

    protected $primaryKey = 'id_penjualan';

    public $timestamps = false;

    protected $fillable = [
        'id_pengguna',
        'kode_penjualan',
        'tanggal_penjualan',
        'total_harga',
        'metode_pembayaran',
        'status_pembayaran',
        'waktu_pembayaran_berhasil',
        'bukti_pembayaran',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_penjualan' => 'datetime',
            'waktu_pembayaran_berhasil' => 'datetime',
            'total_harga' => 'decimal:2',
        ];
    }

    public function pengguna()
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }

    public function details()
    {
        return $this->hasMany(DetailPenjualan::class, 'id_penjualan', 'id_penjualan');
    }
}
