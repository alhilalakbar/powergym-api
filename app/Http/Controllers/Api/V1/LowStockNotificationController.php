<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\LowStockNotificationResource;
use App\Models\AppNotification;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class LowStockNotificationController extends Controller
{
    public function index(Request $request): mixed
    {
        $paginator = AppNotification::query()
            ->where('id_pengguna', $request->user()->id_pengguna)
            ->where('type', 'stock_minimum')
            ->latest('created_at')
            ->latest('id_notification')
            ->paginate(min(max((int) $request->input('per_page', 20), 1), 100))
            ->withQueryString();

        return ApiResponse::success(
            'Notifikasi stok minimum berhasil diambil',
            LowStockNotificationResource::collection($paginator->items()),
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function unreadCount(Request $request): mixed
    {
        return ApiResponse::success('Jumlah notifikasi belum dibaca berhasil diambil', [
            'count' => AppNotification::query()
                ->where('id_pengguna', $request->user()->id_pengguna)
                ->where('type', 'stock_minimum')
                ->whereNull('read_at')
                ->count(),
        ]);
    }

    public function read(Request $request, int $notification): mixed
    {
        $item = AppNotification::query()
            ->where('id_notification', $notification)
            ->where('id_pengguna', $request->user()->id_pengguna)
            ->where('type', 'stock_minimum')
            ->firstOrFail();
        $item->update(['read_at' => $item->read_at ?? now('Asia/Jakarta')]);

        return ApiResponse::success('Notifikasi berhasil ditandai sudah dibaca', new LowStockNotificationResource($item->fresh()));
    }
}
