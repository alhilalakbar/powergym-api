<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\ModuleReportExcelExport;
use App\Exports\ModuleReportPdfExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CheckinReportRequest;
use App\Http\Requests\Api\V1\InventoryReportRequest;
use App\Http\Requests\Api\V1\MembershipReportRequest;
use App\Services\CheckinReportService;
use App\Services\InventoryReportService;
use App\Services\MembershipReportService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ReportModuleController extends Controller
{
    public function __construct(
        private MembershipReportService $membership,
        private CheckinReportService $checkins,
        private InventoryReportService $inventory,
    ) {}

    public function membership(MembershipReportRequest $request)
    {
        $report = $this->membership->report($request->input('start'), $request->input('end'), $request->validated());
        $page = $report['transactions'];
        unset($report['transactions']);

        return ApiResponse::success('Laporan membership berhasil diambil', [...$report, 'transactions' => $page->items()], [
            'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(),
        ]);
    }

    public function checkins(CheckinReportRequest $request)
    {
        $report = $this->checkins->report($request->validated());
        $page = $report['data'];
        unset($report['data']);

        return ApiResponse::success('Laporan check-in berhasil diambil', [...$report, 'data' => $page->items()], [
            'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(),
        ]);
    }

    public function inventory(InventoryReportRequest $request)
    {
        $report = $this->inventory->report($request->validated());
        $page = $report['data'];
        unset($report['data']);

        return ApiResponse::success('Snapshot persediaan berhasil diambil', [...$report, 'data' => $page->items()], [
            'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(),
        ]);
    }

    public function export(Request $request, string $module, string $format)
    {
        abort_unless(in_array($module, ['membership', 'checkins', 'inventory'], true), 404);
        abort_unless(in_array($format, ['pdf', 'xlsx'], true), 404);
        $filters = $request->validate([
            'start' => ['sometimes', 'date_format:Y-m-d'],
            'end' => ['sometimes', 'date_format:Y-m-d'],
            'id_member' => ['sometimes', 'integer'],
            'id_pengguna' => ['sometimes', 'integer'],
            'id_rfid_cards' => ['sometimes', 'integer'],
            'status' => ['sometimes', 'in:pending,aktif,kedaluwarsa'],
            'search' => ['sometimes', 'string', 'max:100'],
            'id_kategori_produk' => ['sometimes', 'integer'],
        ]);
        abort_if(($filters['start'] ?? null) xor ($filters['end'] ?? null), 422);
        $filters['per_page'] = 100;
        $filters['page'] = 1;
        $report = $this->moduleReport($module, $filters);
        $page = $report['transactions'] ?? $report['data'];
        $rows = [];
        do {
            $rows = [...$rows, ...collect($page->items())->map(fn ($row) => is_object($row) ? (array) $row : $row)->all()];
            $filters['page']++;
            if ($filters['page'] <= $page->lastPage()) {
                $report = $this->moduleReport($module, $filters);
                $page = $report['transactions'] ?? $report['data'];
            }
        } while ($filters['page'] <= $page->lastPage());
        $summary = $report['summary'] ?? [];
        $title = match ($module) {
            'membership' => 'Membership', 'checkins' => 'Check-in Member', default => 'Persediaan'
        };

        return $format === 'xlsx'
            ? Excel::download(new ModuleReportExcelExport($title, $summary, $rows), 'laporan-'.strtolower($module).'.xlsx')
            : (new ModuleReportPdfExport($title, $summary, $rows, $request->user()->nama_lengkap, now('Asia/Jakarta')->format('d-m-Y H:i:s')))->response();
    }

    private function moduleReport(string $module, array $filters): array
    {
        return match ($module) {
            'membership' => $this->membership->report($filters['start'] ?? null, $filters['end'] ?? null, $filters),
            'checkins' => $this->checkins->report($filters),
            'inventory' => $this->inventory->report($filters),
        };
    }
}
