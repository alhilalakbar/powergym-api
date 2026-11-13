<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PurchasingReportIndexRequest;
use App\Http\Resources\PurchasingReportResource;
use App\Models\PembelianStok;
use App\Services\PurchasingReportService;
use App\Support\ApiResponse;
use App\Exports\{PurchasingReportExcelExport, PurchasingReportPdfExport};
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class PurchasingReportController extends Controller
{
    public function __construct(private PurchasingReportService $service) {}

    public function index(PurchasingReportIndexRequest $request)
    {
        $paginator = $this->service->list($request->validated());
        return ApiResponse::success('Laporan pembelian stok berhasil diambil', PurchasingReportResource::collection($paginator->items()), [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ]);
    }

    public function show(PembelianStok $purchase)
    {
        return ApiResponse::success('Detail laporan pembelian stok berhasil diambil', new PurchasingReportResource($this->service->detail($purchase)));
    }

    public function export(PurchasingReportIndexRequest $request, string $format)
    {
        $data = $request->validated();
        $rows = $this->service->exportRows($data);
        $payload = ['period' => ['start' => $data['date_from'] ?? null, 'end' => $data['date_to'] ?? null], 'rows' => $rows];
        return $format === 'pdf'
            ? (new PurchasingReportPdfExport($payload, $request->user()->nama_lengkap, now('Asia/Jakarta')->format('d-m-Y H:i:s')))->response()
            : Excel::download(new PurchasingReportExcelExport($rows), 'laporan-pembelian-stok.xlsx');
    }
}
