<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaketMembership extends Model
{
    protected $table = 'paket_membership';

    protected $primaryKey = 'id_paket_membership';

    public $timestamps = false;

    protected $fillable = ['kode_paket_membership', 'nama_paket_membership', 'durasi', 'harga', 'status_paket'];

    protected function casts(): array
    {
        return ['durasi' => 'integer', 'harga' => 'decimal:2'];
    }
}
