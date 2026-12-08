<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppNotification extends Model
{
    protected $table = 'notifications';

    protected $primaryKey = 'id_notification';

    protected $fillable = [
        'id_pengguna', 'type', 'event_key', 'title', 'message', 'entity_type',
        'entity_id', 'product_name', 'stock_actual', 'stock_minimum',
        'stock_shortage', 'status', 'read_at',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'stock_actual' => 'integer',
            'stock_minimum' => 'integer',
            'stock_shortage' => 'integer',
        ];
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Produk::class, 'entity_id', 'id_produk');
    }
}
