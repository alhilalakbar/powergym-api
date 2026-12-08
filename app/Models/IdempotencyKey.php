<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdempotencyKey extends Model
{
    protected $table = 'idempotency_keys';

    protected $primaryKey = 'id_idempotency_key';

    protected $fillable = ['key', 'endpoint', 'id_pengguna', 'request_hash', 'status', 'id_pembelian_stok'];

    public function purchase()
    {
        return $this->belongsTo(PembelianStok::class, 'id_pembelian_stok', 'id_pembelian_stok');
    }
}
