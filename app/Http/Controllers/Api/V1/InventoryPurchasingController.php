<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\{
    CancelPurchaseRequest,
    ConfirmPurchaseRequest,
    DecidePurchaseRequestRequest,
    PayPurchaseRequest,
    ReceiptReportRequest,
    StoreOpeningStockRequest,
    StorePurchaseRequest,
    StorePurchaseRequestRequest,
    StoreReceiptRequest,
    UpdateOpeningStockRequest,
    UpdatePurchaseRequest,
    UpdatePurchaseRequestRequest,
    UploadPurchaseDocumentRequest
};
use App\Http\Resources\InventoryResource;
use App\Jobs\SendPurchaseRequestPushNotification;
use App\Models\{
    PembelianStok,
    PenerimaanPembelian,
    PermintaanPembelian,
    StokAwal
};
use App\Services\InventoryPurchasingService;
use App\Services\PurchaseRequestDocumentService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class InventoryPurchasingController extends Controller
{
    public function __construct(
        private InventoryPurchasingService $service,
        private PurchaseRequestDocumentService $documents
    ) {}

    private function list(
        $query,
        Request $r,
        string $message,
        bool $requestQuota = false
    ): mixed {
        $p = $query
            ->paginate(min(max((int) $r->input('per_page', 20), 1), 100))
            ->withQueryString();

        $items = collect($p->items());

        if ($requestQuota) {
            $this->hydrateRequestQuota($items);
        }

        return ApiResponse::success(
            $message,
            InventoryResource::collection($items),
            [
                'current_page' => $p->currentPage(),
                'per_page' => $p->perPage(),
                'total' => $p->total(),
                'last_page' => $p->lastPage(),
            ]
        );
    }

    public function requests(Request $r)
    {
        $r->validate([
            'lifecycle' => ['sometimes', 'in:berjalan,riwayat,semua'],
        ]);

        $q = PermintaanPembelian::with([
            'details.produk',
            'pengaju',
            'penyetuju',
        ])->latest('id_permintaan');

        if ($r->filled('status_permintaan')) {
            $q->where('status_permintaan', $r->input('status_permintaan'));
        }

        if ($r->filled('search')) {
            $term = '%' . $r->input('search') . '%';

            $q->where(function ($query) use ($term): void {
                $query->where('kode_permintaan', 'like', $term)
                    ->orWhere('alasan', 'like', $term)
                    ->orWhereHas('pengaju', fn($user) => $user
                        ->where('nama_lengkap', 'like', $term)
                        ->orWhere('username', 'like', $term))
                    ->orWhereHas('details.produk', fn($product) => $product
                        ->where('kode_produk', 'like', $term)
                        ->orWhere('nama_produk', 'like', $term));
            });
        }

        $hasRemaining = function ($query): void {
            $query->whereExists(function ($detail): void {
                $detail->select(DB::raw(1))
                    ->from('detail_permintaan_pembelian as dpr')
                    ->whereColumn(
                        'dpr.id_permintaan',
                        'permintaan_pembelian.id_permintaan'
                    )
                    ->whereRaw(
                        '(dpr.jumlah_disetujui - (
                            SELECT COALESCE(SUM(dps.jumlah), 0)
                            FROM detail_pembelian_stok as dps
                            JOIN pembelian_stok as ps
                                ON ps.id_pembelian_stok = dps.id_pembelian_stok
                            WHERE ps.id_permintaan = dpr.id_permintaan
                                AND dps.id_produk = dpr.id_produk
                                AND ps.status_pembelian = ?
                        )) > 0',
                        ['dipesan']
                    );
            });
        };

        $noRemaining = function ($query): void {
            $query->whereNotExists(function ($detail): void {
                $detail->select(DB::raw(1))
                    ->from('detail_permintaan_pembelian as dpr')
                    ->whereColumn(
                        'dpr.id_permintaan',
                        'permintaan_pembelian.id_permintaan'
                    )
                    ->whereRaw(
                        '(dpr.jumlah_disetujui - (
                            SELECT COALESCE(SUM(dps.jumlah), 0)
                            FROM detail_pembelian_stok as dps
                            JOIN pembelian_stok as ps
                                ON ps.id_pembelian_stok = dps.id_pembelian_stok
                            WHERE ps.id_permintaan = dpr.id_permintaan
                                AND dps.id_produk = dpr.id_produk
                                AND ps.status_pembelian = ?
                        )) > 0',
                        ['dipesan']
                    );
            });
        };

        if ($r->boolean('tersedia_untuk_pembelian')) {
            $q->where('status_permintaan', 'disetujui');
            $hasRemaining($q);
        }

        match ($r->input('lifecycle')) {
            'berjalan' => $q->where(function ($query) use ($hasRemaining): void {
                $query->where('status_permintaan', 'pending')
                    ->orWhere(function ($approved) use ($hasRemaining): void {
                        $approved->where('status_permintaan', 'disetujui');
                        $hasRemaining($approved);
                    });
            }),

            'riwayat' => $q->where(function ($query) use ($noRemaining): void {
                $query->where('status_permintaan', 'ditolak')
                    ->orWhere(function ($approved) use ($noRemaining): void {
                        $approved->where('status_permintaan', 'disetujui');
                        $noRemaining($approved);
                    });
            }),

            default => null,
        };

        return $this->list(
            $q,
            $r,
            'Daftar permintaan pembelian berhasil diambil',
            true
        );
    }

    public function request(PermintaanPembelian $request)
    {
        $request->load([
            'details.produk',
            'pengaju',
            'penyetuju',
        ]);

        $this->hydrateRequestQuota(collect([$request]));

        return ApiResponse::success(
            'Detail permintaan pembelian berhasil diambil',
            new InventoryResource($request)
        );
    }

    public function requestDocument(
        Request $httpRequest,
        PermintaanPembelian $request,
        string $type
    ) {
        abort_unless(in_array($type, ['request', 'approval'], true), 404);

        $user = $httpRequest->user()->loadMissing('role');

        abort_unless(
            $user->role?->nama_role === 'Owner'
                || (int) $request->id_pengaju === (int) $user->id_pengguna,
            403
        );

        $pdf = $type === 'request'
            ? $this->documents->requestPdf($request)
            : $this->documents->approvalPdf($request);

        $prefix = $type === 'request'
            ? 'permintaan-pembelian-'
            : 'persetujuan-permintaan-pembelian-';

        $code = preg_replace(
            '/[^A-Za-z0-9._-]+/',
            '-',
            $request->kode_permintaan
        ) ?: 'dokumen';

        return response($pdf->output(), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $prefix . $code . '.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }


    public function storeRequest(StorePurchaseRequestRequest $r)
    {
        $request = $this->service->request(
            $r->user()->id_pengguna,
            $r->validated()
        );

        $ownerIds = \App\Models\Pengguna::whereHas(
            'role',
            fn($q) => $q->where('nama_role', 'Owner')
        )->pluck('id_pengguna');

        foreach ($ownerIds as $ownerId) {
            SendPurchaseRequestPushNotification::dispatch(
                (int) $ownerId,
                $request->id_permintaan,
                'purchase_request_pending',
                "purchase-request:{$request->id_permintaan}:pending"
            );
        }

        return ApiResponse::success(
            'Permintaan pembelian berhasil dibuat',
            new InventoryResource($request),
            null,
            Response::HTTP_CREATED
        );
    }


    public function updateRequest(
        UpdatePurchaseRequestRequest $r,
        PermintaanPembelian $request
    ) {
        return ApiResponse::success(
            'Permintaan pembelian berhasil diperbarui',
            new InventoryResource(
                $this->service->updateRequest(
                    $request,
                    $r->user()->id_pengguna,
                    $r->validated()
                )
            )
        );
    }

    public function decide(
        DecidePurchaseRequestRequest $r,
        PermintaanPembelian $request
    ) {
        $result = $this->service->decide(
            $request,
            $r->user()->id_pengguna,
            $r->string('status')->toString(),
            $r->input('catatan'),
            $r->validated('details')
        );

        $status = $result->status_permintaan;

        $type = $status === 'disetujui'
            ? 'purchase_request_approved'
            : 'purchase_request_rejected';

        SendPurchaseRequestPushNotification::dispatch(
            (int) $result->id_pengaju,
            $result->id_permintaan,
            $type,
            "purchase-request:{$result->id_permintaan}:" .
                ($status === 'disetujui' ? 'approved' : 'rejected')
        );

        return ApiResponse::success(
            'Permintaan pembelian berhasil diproses',
            new InventoryResource($result)
        );
    }

    public function purchases(Request $r)
    {
        $r->validate([
            'lifecycle' => ['sometimes', 'in:berjalan,riwayat,semua'],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $q = PembelianStok::with([
            'details.produk',
            'details.receipts',
            'supplier',
            'request',
            'cancelledBy',
        ])->latest('id_pembelian_stok');

        if ($r->filled('search')) {
            $search = str_replace(
                ['\\', '%', '_'],
                ['\\\\', '\\%', '\\_'],
                $r->input('search')
            );

            $q->whereRaw(
                "kode_pembelian LIKE ? ESCAPE '\\\\'",
                ['%' . $search . '%']
            );
        }

        foreach (
            [
                'status_penerimaan',
                'status_pembelian',
                'status_pembayaran',
                'id_supplier_produk',
                'id_permintaan',
            ] as $field
        ) {
            if ($r->filled($field)) {
                $q->where($field, $r->input($field));
            }
        }

        match ($r->input('lifecycle')) {
            'berjalan' => $q->where(
                fn($query) => $query
                    ->where('status_pembelian', '<>', 'dibatalkan')
                    ->where('status_penerimaan', '<>', 'selesai_diterima')
            ),

            'riwayat' => $q->where(
                fn($query) => $query
                    ->where('status_pembelian', 'dibatalkan')
                    ->orWhere('status_penerimaan', 'selesai_diterima')
            ),

            default => null,
        };

        return $this->list(
            $q,
            $r,
            'Daftar pembelian stok berhasil diambil'
        );
    }

    public function purchase(PembelianStok $purchase)
    {
        return ApiResponse::success(
            'Detail pembelian stok berhasil diambil',
            new InventoryResource(
                $purchase->load([
                    'details.produk',
                    'details.receipts',
                    'supplier',
                    'request',
                    'receipts.details.purchaseDetail',
                    'cancelledBy',
                    'paidBy',
                ])
            )
        );
    }

    public function storePurchase(StorePurchaseRequest $r)
    {
        $requestId = $r->header('X-Request-ID') ?: (string) Str::uuid();
        $key = $r->header('Idempotency-Key');
        $userId = $r->user()->id_pengguna;
        $started = microtime(true);

        Log::info('purchase.create.request_started', [
            'request_id' => $requestId,
            'idempotency_key' => $key,
            'user_id' => $userId,
            'method' => $r->method(),
            'endpoint' => $r->path(),
            'started_at' => now()->toIso8601String(),
        ]);

        try {
            $purchase = $this->service->purchase(
                $userId,
                $r->validated(),
                $key,
                $requestId
            );

            $response = ApiResponse::success(
                'Pembelian stok berhasil dibuat',
                new InventoryResource($purchase),
                null,
                Response::HTTP_CREATED
            );

            Log::info('purchase.create.response_sent', [
                'request_id' => $requestId,
                'idempotency_key' => $key,
                'user_id' => $userId,
                'purchase_id' => $purchase->id_pembelian_stok,
                'purchase_code' => $purchase->kode_pembelian,
                'http_status' => Response::HTTP_CREATED,
                'duration_ms' => round((microtime(true) - $started) * 1000, 2),
            ]);

            return $response->header('X-Request-ID', $requestId);
        } catch (Throwable $e) {
            Log::error('purchase.create.request_failed', [
                'request_id' => $requestId,
                'idempotency_key' => $key,
                'user_id' => $userId,
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'duration_ms' => round((microtime(true) - $started) * 1000, 2),
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e;
        }
    }

    public function updatePurchase(
        UpdatePurchaseRequest $r,
        PembelianStok $purchase
    ) {
        return ApiResponse::success(
            'Pembelian stok berhasil diperbarui',
            new InventoryResource(
                $this->service->updatePurchase($purchase, $r->validated())
            )
        );
    }

    public function confirmPurchase(
        ConfirmPurchaseRequest $r,
        PembelianStok $purchase
    ) {
        return ApiResponse::success(
            'Pesanan pembelian berhasil dikonfirmasi',
            new InventoryResource(
                $this->service->confirmPurchase($purchase)
            )
        );
    }

    public function cancelPurchase(
        CancelPurchaseRequest $r,
        PembelianStok $purchase
    ) {
        return ApiResponse::success(
            'Pembelian stok berhasil dibatalkan',
            new InventoryResource(
                $this->service->cancelPurchase(
                    $purchase,
                    $r->user()->id_pengguna,
                    $r->validated('alasan_pembatalan')
                )
            )
        );
    }

    public function payPurchase(
        PayPurchaseRequest $r,
        PembelianStok $purchase
    ) {
        return ApiResponse::success(
            'Pembelian stok berhasil dilunasi',
            new InventoryResource(
                $this->service->payPurchase(
                    $purchase,
                    $r->user()->id_pengguna,
                    $r->file('bukti_pembayaran')
                )
            )
        );
    }

    public function uploadDocument(
        UploadPurchaseDocumentRequest $r,
        PembelianStok $purchase,
        string $type
    ) {
        abort_unless(
            in_array($type, ['bukti_pembayaran', 'bukti_nota'], true),
            404
        );

        return ApiResponse::success(
            'Dokumen pembelian berhasil disimpan',
            new InventoryResource(
                $this->service->uploadDocument(
                    $purchase,
                    $type,
                    $r->file('document'),
                    $r->user()->id_pengguna
                )
            )
        );
    }

    public function document(PembelianStok $purchase, string $type)
    {
        abort_unless(
            in_array($type, ['bukti_pembayaran', 'bukti_nota'], true),
            404
        );

        $path = $purchase->{$type};

        abort_if(
            !$path || !str_starts_with($path, $type . '/'),
            404
        );

        $disk = Storage::disk('purchase_documents');

        abort_unless($disk->exists($path), 404);

        try {
            $stream = $disk->readStream($path);
        } catch (Throwable) {
            abort(404);
        }

        abort_unless(is_resource($stream), 404);

        return response()->streamDownload(
            function () use ($stream): void {
                fpassthru($stream);
                fclose($stream);
            },
            basename($path),
            [
                'Content-Type' => $disk->mimeType($path)
                    ?: 'application/octet-stream',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }


    public function receipt(
        StoreReceiptRequest $r,
        PembelianStok $purchase
    ) {
        return ApiResponse::success(
            'Penerimaan barang berhasil dicatat',
            new InventoryResource(
                $this->service->receive(
                    $purchase,
                    $r->user()->id_pengguna,
                    $r->validated()
                )
            ),
            null,
            Response::HTTP_CREATED
        );
    }

    /**
     * Detail satu penerimaan barang.
     */
    public function receiptDetail(PenerimaanPembelian $receipt)
    {
        return ApiResponse::success(
            'Detail penerimaan barang berhasil diambil',
            new InventoryResource(
                $receipt->load([
                    'purchase.supplier',
                    'penerima',
                    'details.purchaseDetail.produk',
                ])
            )
        );
    }

    public function receipts(Request $r)
    {
        $r->validate([
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $q = PenerimaanPembelian::with([
            'details.purchaseDetail.produk',
            'purchase.supplier',
            'penerima',
        ])->latest('id_penerimaan');

        if ($r->filled('search')) {
            $search = str_replace(
                ['\\', '%', '_'],
                ['\\\\', '\\%', '\\_'],
                $r->input('search')
            );

            $q->whereRaw(
                "kode_penerimaan LIKE ? ESCAPE '\\\\'",
                ['%' . $search . '%']
            );
        }

        return $this->list(
            $q,
            $r,
            'Daftar penerimaan barang berhasil diambil'
        );
    }

    public function reportReceipts(ReceiptReportRequest $r)
    {
        $q = PenerimaanPembelian::with([
            'details.purchaseDetail.produk',
            'purchase.supplier',
        ])->latest('id_penerimaan');

        if ($r->filled('search')) {
            $search = str_replace(
                ['\\', '%', '_'],
                ['\\\\', '\\%', '\\_'],
                $r->input('search')
            );

            $q->whereRaw(
                "kode_penerimaan LIKE ? ESCAPE '\\\\'",
                ['%' . $search . '%']
            );
        }

        if ($r->filled('id_pembelian_stok')) {
            $q->where(
                'id_pembelian_stok',
                $r->integer('id_pembelian_stok')
            );
        }

        if ($r->filled('id_supplier_produk')) {
            $q->whereHas(
                'purchase',
                fn($purchase) => $purchase->where(
                    'id_supplier_produk',
                    $r->integer('id_supplier_produk')
                )
            );
        }

        if ($r->filled('date_from')) {
            $q->whereDate('tanggal_penerimaan', '>=', $r->input('date_from'));
        }

        if ($r->filled('date_to')) {
            $q->whereDate('tanggal_penerimaan', '<=', $r->input('date_to'));
        }

        return $this->list(
            $q,
            $r,
            'Riwayat penerimaan stok berhasil diambil'
        );
    }

    public function opening(StoreOpeningStockRequest $r)
    {
        return ApiResponse::success(
            'Stok awal berhasil dicatat',
            new InventoryResource(
                $this->service->opening(
                    $r->user()->id_pengguna,
                    $r->validated()
                )
            ),
            null,
            Response::HTTP_CREATED
        );
    }

    public function openings(Request $r)
    {
        $q = StokAwal::with([
            'details.produk',
            'pengguna',
        ])->latest('id_stok_awal');

        if ($r->filled('status_stok_awal')) {
            $q->where('status_stok_awal', $r->input('status_stok_awal'));
        }

        if ($r->filled('search')) {
            $search = $r->input('search');

            $q->where(function ($query) use ($search) {
                $query->where('kode_stok_awal', 'like', "%{$search}%")
                    ->orWhere('catatan', 'like', "%{$search}%")
                    ->orWhereHas('pengguna', fn($user) => $user
                        ->where('nama_lengkap', 'like', "%{$search}%"))
                    ->orWhereHas('details.produk', fn($product) => $product
                        ->where('kode_produk', 'like', "%{$search}%")
                        ->orWhere('nama_produk', 'like', "%{$search}%"));
            });
        }

        return $this->list(
            $q,
            $r,
            'Daftar stok awal berhasil diambil'
        );
    }

    public function openingDetail(StokAwal $stock)
    {
        return ApiResponse::success(
            'Detail stok awal berhasil diambil',
            new InventoryResource(
                $stock->load([
                    'details.produk',
                    'pengguna',
                ])
            )
        );
    }

    public function updateOpening(
        UpdateOpeningStockRequest $r,
        StokAwal $stock
    ) {
        return ApiResponse::success(
            'Draft stok awal berhasil diperbarui',
            new InventoryResource(
                $this->service->updateOpening($stock, $r->validated())
            )
        );
    }

    public function deleteOpening(StokAwal $stock)
    {
        $this->service->deleteOpening($stock);

        return ApiResponse::success(
            'Draft stok awal berhasil dihapus'
        );
    }

    public function postOpening(StokAwal $stock)
    {
        return ApiResponse::success(
            'Stok awal berhasil diposting',
            new InventoryResource(
                $this->service->postOpening($stock)
            )
        );
    }

    private function hydrateRequestQuota(Collection $requests): void
    {
        if ($requests->isEmpty()) {
            return;
        }

        $totals = DB::table('detail_pembelian_stok as dps')
            ->join(
                'pembelian_stok as ps',
                'ps.id_pembelian_stok',
                '=',
                'dps.id_pembelian_stok'
            )
            ->whereIn(
                'ps.id_permintaan',
                $requests->pluck('id_permintaan')
            )
            ->where('ps.status_pembelian', 'dipesan')
            ->select(
                'ps.id_permintaan',
                'dps.id_produk',
                DB::raw('SUM(dps.jumlah) as jumlah_sudah_dipesan')
            )
            ->groupBy('ps.id_permintaan', 'dps.id_produk')
            ->get()
            ->keyBy(
                fn($row) => $row->id_permintaan . ':' . $row->id_produk
            );

        foreach ($requests as $request) {
            foreach ($request->details as $detail) {
                $key = $request->id_permintaan . ':' . $detail->id_produk;

                $ordered = (int) (
                    $totals->get($key)->jumlah_sudah_dipesan ?? 0
                );

                $detail->setAttribute('jumlah_sudah_dipesan', $ordered);

                $detail->setAttribute(
                    'jumlah_tersisa',
                    max(
                        0,
                        (int) ($detail->jumlah_disetujui ?? 0) - $ordered
                    )
                );
            }
        }
    }
}
