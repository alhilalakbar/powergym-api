<?php

namespace App\Http\Resources;

use App\Models\AppNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LowStockNotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var AppNotification $notification */
        $notification = $this->resource;

        return [
            'id' => (int) $notification->id_notification,
            'event_key' => $notification->event_key,
            'type' => $notification->type,
            'title' => $notification->title,
            'message' => $notification->message,
            'entity_type' => $notification->entity_type,
            'entity_id' => (int) $notification->entity_id,
            'entity_code' => $notification->product_name,
            'product_name' => $notification->product_name,
            'stock_actual' => (int) $notification->stock_actual,
            'stock_minimum' => (int) $notification->stock_minimum,
            'stock_shortage' => (int) $notification->stock_shortage,
            'status' => $notification->status,
            'action' => 'Lihat Produk',
            'read_at' => $notification->read_at?->copy()->timezone('Asia/Jakarta')->toIso8601String(),
            'created_at' => $notification->created_at?->copy()->timezone('Asia/Jakarta')->toIso8601String(),
        ];
    }
}
