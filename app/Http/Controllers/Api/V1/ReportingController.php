<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\ReportExcelExport;
use App\Exports\ReportPdfExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReportComparisonRequest;
use App\Http\Requests\Api\V1\ReportExportHistoryRequest;
use App\Http\Requests\Api\V1\ReportExportRequest;
use App\Http\Requests\Api\V1\ReportPeriodRequest;
use App\Http\Requests\Api\V1\ReportProductRequest;
use App\Http\Requests\Api\V1\ReportTransactionRequest;
use App\Http\Requests\Api\V1\ReportTrendRequest;
use App\Http\Resources\ReportExportResource;
use App\Http\Resources\ReportResource;
use App\Http\Resources\ReportTransactionResource;
use App\Models\PembayaranMembership;
use App\Models\Penjualan;
use App\Models\ReportExport;
use App\Models\Visit;
use App\Services\ReportingService;
use App\Support\ApiResponse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportingController extends Controller
{
    public function __construct(private ReportingService $service) {}

    public function summary(ReportPeriodRequest $request)
    {
        return ApiResponse::success('Ringkasan laporan berhasil diambil', new ReportResource($this->service->summary($request->input('start'), $request->input('end'))));
    }

    public function trend(ReportTrendRequest $request)
    {
        return ApiResponse::success('Tren pendapatan berhasil diambil', ReportResource::collection($this->service->revenueTrend($request->string('period')->toString(), $request->string('start')->toString(), $request->string('end')->toString())));
    }

    public function comparison(ReportComparisonRequest $request)
    {
        return ApiResponse::success('Perbandingan pendapatan berhasil diambil', new ReportResource($this->service->comparison($request->string('period')->toString(), $request->string('start')->toString(), $request->string('end')->toString())));
    }

    public function products(ReportProductRequest $request)
    {
        $paginator = $this->service->productAnalysis(
            $request->input('start'),
            $request->input('end'),
            $request->input('limit', 'all'),
            $request->has('page') || $request->has('per_page') ? $request->integer('page', 1) : null,
            $request->integer('per_page', 20),
        );
        if ($paginator instanceof LengthAwarePaginator) {
            return ApiResponse::success('Analisis produk berhasil diambil', ReportResource::collection($paginator->items()), [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ]);
        }

        return ApiResponse::success('Analisis produk berhasil diambil', ReportResource::collection($paginator));
    }

    public function paymentMethods(ReportPeriodRequest $request)
    {
        return ApiResponse::success('Analisis metode pembayaran berhasil diambil', new ReportResource($this->service->paymentMethodAnalysis($request->input('start'), $request->input('end'))));
    }

    public function transactions(ReportTransactionRequest $request)
    {
        $paginator = $this->service->transactions($request->string('category')->toString(), $request->validated());

        return ApiResponse::success('Detail transaksi laporan berhasil diambil', ReportTransactionResource::collection($paginator->items()), [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ]);
    }

    public function paymentProof(string $category, int $id): StreamedResponse
    {
        $configuration = match ($category) {
            'sales' => [Penjualan::class, 'id_penjualan', 'bukti_pembayaran/transaksi_penjualan/', 'sales_payment_proofs', 'sales-payment-proofs/'],
            'membership' => [PembayaranMembership::class, 'id_pembayaran_membership', 'bukti_pembayaran/pembayaran_membership/', 'membership_payment_proofs', 'payment-proofs/'],
            'visits' => [Visit::class, 'id_visit', 'bukti_pembayaran/pembayaran_visit/', 'visit_payment_proofs', null],
            default => abort(404),
        };

        $record = $configuration[0]::where($configuration[1], $id)->first();
        abort_unless($record !== null, 404);

        $path = $record->bukti_pembayaran;
        abort_if($configuration[2] === null || $path === null, 404);
        $disk = null;
        if (str_starts_with($path, $configuration[2])) {
            $disk = Storage::disk($configuration[3]);
        } elseif ($configuration[4] !== null && str_starts_with($path, $configuration[4])) {
            $disk = Storage::disk('local');
        }
        abort_unless($disk !== null, 404);
        abort_unless($disk->exists($path), 404);

        $stream = $disk->readStream($path);
        abort_unless(is_resource($stream), 404);

        return response()->streamDownload(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, basename($path), [
            'Content-Type' => $disk->mimeType($path) ?: 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function visitPaymentProof(int $id): StreamedResponse
    {
        return $this->paymentProof('visits', $id);
    }

    public function export(ReportExportRequest $request, string $format)
    {
        $data = $this->service->exportData(
            $request->input('start'),
            $request->input('end'),
            $request->input('category', 'all'),
            $request->input('sections', []),
        );
        $response = $format === 'pdf'
            ? (new ReportPdfExport($data, $request->user()->nama_lengkap, now('Asia/Jakarta')->format('d-m-Y H:i:s')))->response()
            : Excel::download(new ReportExcelExport($data), 'laporan-power-gym.xlsx');

        ReportExport::create([
            'id_pengguna' => $request->user()->id_pengguna,
            'format' => $format,
            'periode' => ['start' => $request->input('start'), 'end' => $request->input('end')],
            'kategori' => [
                'module' => $request->input('module', 'legacy'),
                'value' => $request->input('category', 'all'),
            ],
            'bagian_laporan' => $request->input('sections', ['summary', 'trend', 'comparison', 'products', 'payment_methods', 'transactions']),
            'created_at' => now('Asia/Jakarta'),
        ]);

        return $response;
    }

    public function exportHistory(ReportExportHistoryRequest $request)
    {
        $paginator = ReportExport::query()
            ->with('pengguna:id_pengguna,nama_lengkap')
            ->latest('created_at')
            ->paginate($request->integer('per_page', 20))
            ->withQueryString();

        return ApiResponse::success('Riwayat ekspor laporan berhasil diambil', ReportExportResource::collection($paginator->items()), [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ]);
    }
}
