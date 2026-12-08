<?php

namespace App\Services;

use App\Jobs\SendLowStockPushNotification;
use App\Models\AppNotification;
use App\Models\Pengguna;
use App\Models\ProductStockAlertState;
use App\Models\Produk;

class LowStockNotificationService
{
    public const TYPE = 'stock_minimum';

    public function evaluate(Produk $product): void
    {
        $product->loadMissing('kategori');
        ProductStockAlertState::query()->insertOrIgnore([
            'id_produk' => $product->id_produk,
            'is_low_stock' => false,
            'stock_snapshot' => (int) $product->stok,
            'minimum_stock_snapshot' => (int) $product->stok_minimum,
            'created_at' => now('Asia/Jakarta'),
            'updated_at' => now('Asia/Jakarta'),
        ]);
        $state = ProductStockAlertState::query()
            ->where('id_produk', $product->id_produk)
            ->lockForUpdate()
            ->firstOrFail();

        $isLow = $product->status_produk === 'aktif'
            && (int) $product->stok <= (int) $product->stok_minimum;

        if (! $isLow) {
            $state->update([
                'is_low_stock' => false,
                'recovered_at' => $state->is_low_stock ? now('Asia/Jakarta') : $state->recovered_at,
                'stock_snapshot' => (int) $product->stok,
                'minimum_stock_snapshot' => (int) $product->stok_minimum,
            ]);

            return;
        }

        if ($state->is_low_stock) {
            $state->update([
                'stock_snapshot' => (int) $product->stok,
                'minimum_stock_snapshot' => (int) $product->stok_minimum,
            ]);

            return;
        }

        $enteredAt = now('Asia/Jakarta');
        $eventKey = 'stock-minimum:'.$product->id_produk.':'.$enteredAt->format('YmdHisv');
        $title = 'Stok Minimum';
        $message = 'Stok produk telah mencapai batas minimum. Segera ajukan Purchase Request untuk memenuhi kebutuhan persediaan.';
        $admins = Pengguna::query()->whereHas('role', fn ($query) => $query->where('nama_role', 'Admin'))->get(['id_pengguna']);

        foreach ($admins as $admin) {
            $notification = AppNotification::firstOrCreate(
                ['id_pengguna' => $admin->id_pengguna, 'event_key' => $eventKey],
                [
                    'type' => self::TYPE,
                    'title' => $title,
                    'message' => $message,
                    'entity_type' => 'produk',
                    'entity_id' => $product->id_produk,
                    'product_name' => $product->nama_produk,
                    'stock_actual' => (int) $product->stok,
                    'stock_minimum' => (int) $product->stok_minimum,
                    'stock_shortage' => max(0, (int) $product->stok_minimum - (int) $product->stok),
                    'status' => 'Perlu restock',
                ],
            );

            SendLowStockPushNotification::dispatch($notification->id_notification)->afterCommit();
        }

        $state->update([
            'is_low_stock' => true,
            'entered_low_stock_at' => $enteredAt,
            'recovered_at' => null,
            'stock_snapshot' => (int) $product->stok,
            'minimum_stock_snapshot' => (int) $product->stok_minimum,
        ]);
    }
}
