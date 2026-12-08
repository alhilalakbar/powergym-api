<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexVisitRequest;
use App\Http\Requests\Api\V1\StoreVisitProofRequest;
use App\Http\Requests\Api\V1\StoreVisitRequest;
use App\Http\Resources\VisitResource;
use App\Models\Visit;
use App\Services\VisitService;
use App\Support\ApiResponse;
use Symfony\Component\HttpFoundation\Response;

class VisitController extends Controller
{
    public function __construct(private VisitService $service) {}

    public function store(StoreVisitRequest $request)
    {
        return ApiResponse::success('Kunjungan nonmember berhasil dibuat', new VisitResource($this->service->create($request->user()->id_pengguna, $request->string('metode_pembayaran')->toString())), null, Response::HTTP_CREATED);
    }

    public function index(IndexVisitRequest $request)
    {
        $query = Visit::with('pengguna')->orderByDesc('tanggal_kunjungan')->orderByDesc('id_visit');
        if ($request->filled('search')) {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $request->input('search'));
            $query->whereRaw("kode_visit LIKE ? ESCAPE '\\\\'", ['%'.$search.'%']);
        }
        foreach (['status_pembayaran', 'metode_pembayaran'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->input($field));
            }
        }
        if ($request->filled('date_from')) {
            $query->whereDate('tanggal_kunjungan', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('tanggal_kunjungan', '<=', $request->input('date_to'));
        }
        $paginator = $query->paginate(min(max((int) $request->input('per_page', 20), 1), 100))->withQueryString();

        return ApiResponse::success('Daftar kunjungan nonmember berhasil diambil', VisitResource::collection($paginator->items()), [
            'current_page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(),
            'total' => $paginator->total(), 'last_page' => $paginator->lastPage(),
        ]);
    }

    public function show(Visit $visit)
    {
        return ApiResponse::success('Detail kunjungan nonmember berhasil diambil', new VisitResource($visit->load('pengguna')));
    }

    public function confirm(Visit $visit)
    {
        return ApiResponse::success('Pembayaran kunjungan berhasil dikonfirmasi', new VisitResource($this->service->confirm($visit)));
    }

    public function proof(StoreVisitProofRequest $request, Visit $visit)
    {
        return ApiResponse::success('Bukti pembayaran visit berhasil diunggah', new VisitResource($this->service->uploadProof($visit, $request->file('bukti_pembayaran'))));
    }

    public function cancel(Visit $visit)
    {
        return ApiResponse::success('Kunjungan nonmember berhasil dibatalkan', new VisitResource($this->service->cancel($visit)));
    }
}
