<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\RfidConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexMemberCheckinRequest;
use App\Http\Requests\Api\V1\PreviewMemberCheckinRequest;
use App\Http\Requests\Api\V1\StoreMemberCheckinRequest;
use App\Http\Resources\MemberCheckinPreviewResource;
use App\Http\Resources\MemberCheckinResource;
use App\Models\Member;
use App\Models\MemberCheckin;
use App\Services\RfidCheckinService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MemberCheckinController extends Controller
{
    public function __construct(private RfidCheckinService $service) {}

    public function store(StoreMemberCheckinRequest $request)
    {
        return ApiResponse::success('Check-in member berhasil dicatat', new MemberCheckinResource($this->service->checkin($request->string('uuid_kartu')->toString(), $request->user()->id_pengguna)), null, Response::HTTP_CREATED);
    }

    public function preview(PreviewMemberCheckinRequest $request)
    {
        try {
            $preview = $this->service->preview($request->string('uuid_kartu')->toString());

            return ApiResponse::success('Preview member berhasil diambil', new MemberCheckinPreviewResource($preview));
        } catch (RfidConflictException $exception) {
            return ApiResponse::error(
                $exception->getMessage(),
                ['reason' => $exception->reason()],
                Response::HTTP_CONFLICT,
            );
        }
    }

    public function index(IndexMemberCheckinRequest $request)
    {
        return $this->collection($this->filteredQuery($request), $request, 'Riwayat check-in berhasil diambil');
    }

    public function member(IndexMemberCheckinRequest $request, Member $member)
    {
        return $this->collection($this->filteredQuery($request)->where('id_member', $member->id_member), $request, 'Riwayat check-in member berhasil diambil');
    }

    private function filteredQuery(Request $request)
    {
        $query = MemberCheckin::with(['member', 'rfidCard', 'pengguna'])->orderByDesc('tanggal_checkin')->orderByDesc('id_member_checkins');
        foreach (['id_member', 'id_rfid_cards', 'id_pengguna'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->input($field));
            }
        }
        if ($request->filled('uuid_kartu')) {
            $query->whereHas('rfidCard', fn ($q) => $q->where('uuid_kartu', $request->input('uuid_kartu')));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('tanggal_checkin', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('tanggal_checkin', '<=', $request->input('date_to'));
        }

        return $query;
    }

    private function collection($query, Request $request, string $message)
    {
        $paginator = $query->paginate(min(max((int) $request->input('per_page', 20), 1), 100))->withQueryString();

        return ApiResponse::success($message, MemberCheckinResource::collection($paginator->items()), [
            'current_page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage(),
        ]);
    }
}
