<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\RfidConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexRfidCardRequest;
use App\Http\Requests\Api\V1\ResolveRfidMemberRequest;
use App\Http\Requests\Api\V1\StoreRfidCardRequest;
use App\Http\Resources\RfidCardResource;
use App\Http\Resources\RfidMemberResolutionResource;
use App\Models\Member;
use App\Models\RfidCard;
use App\Services\RfidCheckinService;
use App\Services\RfidMemberResolver;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RfidController extends Controller
{
    public function __construct(
        private RfidCheckinService $service,
        private RfidMemberResolver $resolver,
    ) {}

    public function resolve(ResolveRfidMemberRequest $request)
    {
        try {
            return ApiResponse::success(
                'Member berdasarkan kartu RFID berhasil ditemukan',
                new RfidMemberResolutionResource($this->resolver->resolve($request->string('uuid_kartu')->toString())),
            );
        } catch (RfidConflictException $exception) {
            $status = $exception->reason() === 'uid_not_found' ? Response::HTTP_NOT_FOUND : Response::HTTP_CONFLICT;

            return ApiResponse::error($exception->getMessage(), ['reason' => $exception->reason()], $status);
        }
    }

    public function globalIndex(IndexRfidCardRequest $request)
    {
        $query = RfidCard::with('member')
            ->when($request->filled('search'), fn ($q) => $q->where('uuid_kartu', 'like', '%'.$request->string('search')->trim().'%'))
            ->when($request->input('status_kartu', 'all') !== 'all', fn ($q) => $q->where('status_kartu', $request->input('status_kartu')))
            ->orderBy('uuid_kartu')
            ->orderBy('id_rfid_cards');
        $paginator = $query->paginate(min(max($request->integer('per_page', 20), 1), 100))->withQueryString();

        return ApiResponse::success('Daftar kartu RFID berhasil diambil', RfidCardResource::collection($paginator->items()), [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ]);
    }

    public function index(Member $member, Request $request)
    {
        $paginator = $member->rfidCards()->latest('id_rfid_cards')->paginate(min(max((int) $request->input('per_page', 20), 1), 100))->withQueryString();

        return ApiResponse::success('Riwayat kartu RFID berhasil diambil', RfidCardResource::collection($paginator->items()), [
            'current_page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage(),
        ]);
    }

    public function store(StoreRfidCardRequest $request, Member $member)
    {
        [$operation, $card] = $this->service->registerCard($member, $request->string('uuid_kartu')->toString());

        return ApiResponse::success($operation === 'registration' ? 'Kartu RFID berhasil didaftarkan' : 'Kartu RFID berhasil diganti', [
            'operation' => $operation, 'card' => new RfidCardResource($card),
        ], null, Response::HTTP_CREATED);
    }

    public function show(RfidCard $rfidCard)
    {
        return ApiResponse::success('Detail kartu RFID berhasil diambil', new RfidCardResource($rfidCard->load('member')));
    }
}
