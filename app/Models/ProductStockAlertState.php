<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductStockAlertState extends Model
{
    protected $table = 'product_stock_alert_states';

    protected $primaryKey = 'id_product_stock_alert_state';

    protected $fillable = [
        'id_produk', 'is_low_stock', 'entered_low_stock_at', 'recovered_at',
        'stock_snapshot', 'minimum_stock_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'is_low_stock' => 'boolean',
            'entered_low_stock_at' => 'datetime',
            'recovered_at' => 'datetime',
            'stock_snapshot' => 'integer',
            'minimum_stock_snapshot' => 'integer',
        ];
    }
}
