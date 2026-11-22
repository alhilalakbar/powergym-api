<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActiveNotificationResource;
use App\Services\ActiveNotificationService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(private ActiveNotificationService $service) {}

    public function active(Request $request): mixed
    {
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $paginator = $this->service->activeFor($request->user(), $perPage);
        $items = collect($paginator->items())
            ->map(fn ($item) => (new ActiveNotificationResource($item))->toArray($request))
            ->values();

        return ApiResponse::success(
            'Notifikasi aktif berhasil diambil',
            $items,
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }
}
