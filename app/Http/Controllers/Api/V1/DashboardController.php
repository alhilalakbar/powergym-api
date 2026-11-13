<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\DashboardPeriodRequest;
use App\Http\Resources\DashboardResource;
use App\Services\DashboardService;
use App\Support\ApiResponse;

class DashboardController extends Controller
{
    public function __construct(private DashboardService $service) {}

    public function show(DashboardPeriodRequest $request)
    {
        $user = $request->user()->loadMissing('role');
        $data = $this->service->forRole($user->role->nama_role, $request->input('period', 'today'), $request->input('start'), $request->input('end'));

        return ApiResponse::success('Dashboard berhasil diambil', new DashboardResource($data));
    }
}
