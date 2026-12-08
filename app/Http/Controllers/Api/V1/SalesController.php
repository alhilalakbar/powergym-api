<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreSaleProofRequest;
use App\Http\Requests\Api\V1\StoreSaleRequest;
use App\Http\Resources\SaleResource;
use App\Models\Penjualan;
use App\Services\SalesService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SalesController extends Controller
{
    public function __construct(private SalesService $service) {}

    public function sales(Request $request)
    {
        $request->validate([
            'search' => ['sometimes', 'string', 'max:100'],
        ]);
        $query = Penjualan::with(['details.produk', 'pengguna'])->latest('id_penjualan');
        if ($request->filled('search')) {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $request->input('search'));
            $query->whereRaw("kode_penjualan LIKE ? ESCAPE '\\\\'", ['%'.$search.'%']);
        }
        foreach (['status_pembayaran', 'metode_pembayaran'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->input($field));
            }
        }
        $paginator = $query->paginate(min(max((int) $request->input('per_page', 20), 1), 100))->withQueryString();

        return ApiResponse::success('Daftar penjualan berhasil diambil', SaleResource::collection($paginator->items()), [
            'current_page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(),
            'total' => $paginator->total(), 'last_page' => $paginator->lastPage(),
        ]);
    }

    public function store(StoreSaleRequest $request)
    {
        return ApiResponse::success('Penjualan berhasil dibuat', new SaleResource($this->service->create($request->user()->id_pengguna, $request->validated())), null, Response::HTTP_CREATED);
    }

    public function sale(Penjualan $sale)
    {
        return ApiResponse::success('Detail penjualan berhasil diambil', new SaleResource($sale->load(['details.produk', 'pengguna'])));
    }

    public function proof(StoreSaleProofRequest $request, Penjualan $sale)
    {
        return ApiResponse::success('Bukti pembayaran berhasil diunggah', new SaleResource($this->service->uploadProof($sale, $request->file('bukti_pembayaran'))));
    }

    public function confirm(Penjualan $sale)
    {
        return ApiResponse::success('Penjualan berhasil dikonfirmasi', new SaleResource($this->service->confirm($sale)));
    }

    public function cancel(Penjualan $sale)
    {
        return ApiResponse::success('Penjualan berhasil dibatalkan', new SaleResource($this->service->cancel($sale)));
    }
}
