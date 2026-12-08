<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreMembershipRequest;
use App\Http\Requests\Api\V1\StorePaymentRequest;
use App\Http\Resources\MembershipResource;
use App\Http\Resources\PaymentResource;
use App\Models\Member;
use App\Models\Membership;
use App\Models\PembayaranMembership;
use App\Services\MembershipPaymentService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MembershipPaymentController extends Controller
{
    public function __construct(private MembershipPaymentService $service) {}

    private function collection($query, Request $request, string $message, string $resource): mixed
    {
        $paginator = $query->paginate(min(max((int) $request->input('per_page', 20), 1), 100))->withQueryString();

        return ApiResponse::success($message, $resource === 'membership' ? MembershipResource::collection($paginator->items()) : PaymentResource::collection($paginator->items()), ['current_page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()]);
    }

    public function memberships(Request $request)
    {
        $q = Membership::with(['member', 'paket', 'pembayaran'])->latest('id_membership');
        if ($request->filled('id_member')) {
            $q->where('id_member', $request->input('id_member'));
        }
        if ($request->filled('status_membership')) {
            $q->where('status_membership', $request->input('status_membership'));
        }

        return $this->collection($q, $request, 'Daftar membership berhasil diambil', 'membership');
    }

    public function membership(Membership $membership)
    {
        return ApiResponse::success('Detail membership berhasil diambil', new MembershipResource($membership->load(['member', 'paket', 'pembayaran'])));
    }

    public function memberHistory(Member $member)
    {
        return $this->collection($member->memberships()->with(['paket', 'pembayaran'])->latest('id_membership'), request(), 'Riwayat membership berhasil diambil', 'membership');
    }

    public function storeMembership(StoreMembershipRequest $request)
    {
        return ApiResponse::success('Membership berhasil dibuat', new MembershipResource($this->service->createMembership($request->integer('id_member'), $request->integer('id_paket_membership'))->load(['member', 'paket'])), null, Response::HTTP_CREATED);
    }

    public function payments(Request $request)
    {
        $request->validate([
            'lifecycle' => ['sometimes', 'in:berjalan,riwayat,semua'],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);
        $q = PembayaranMembership::with(['membership.member', 'membership.paket'])
            ->latest('id_pembayaran_membership');
        foreach (['status_pembayaran', 'metode_pembayaran'] as $field) {
            if ($request->filled($field)) {
                $q->where($field, $request->input($field));
            }
        }
        if ($request->filled('id_member')) {
            $q->whereHas('membership', fn ($x) => $x->where('id_member', $request->input('id_member')));
        }
        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->trim().'%';
            $q->where(function ($query) use ($term): void {
                $query->where('kode_pembayaran_membership', 'like', $term)
                    ->orWhereHas('membership.member', fn ($member) => $member->where('nama_member', 'like', $term));
            });
        }
        match ($request->input('lifecycle')) {
            'berjalan' => $q->where('status_pembayaran', 'pending'),
            'riwayat' => $q->whereIn('status_pembayaran', ['berhasil', 'dibatalkan']),
            default => null,
        };

        return $this->collection($q, $request, 'Daftar pembayaran berhasil diambil', 'payment');
    }

    public function payment(PembayaranMembership $payment)
    {
        return ApiResponse::success('Detail pembayaran berhasil diambil', new PaymentResource($payment->load([
            'membership.member',
            'membership.paket',
        ])));
    }

    public function memberPayments(Member $member)
    {
        return $this->collection(PembayaranMembership::with('membership')->whereHas('membership', fn ($q) => $q->where('id_member', $member->id_member))->latest('id_pembayaran_membership'), request(), 'Riwayat pembayaran berhasil diambil', 'payment');
    }

    public function storePayment(StorePaymentRequest $request)
    {
        return ApiResponse::success('Pembayaran berhasil dibuat', new PaymentResource($this->service->createPayment(Membership::findOrFail($request->integer('id_membership')), $request->string('metode_pembayaran')->toString(), $request->user()->id_pengguna)), null, Response::HTTP_CREATED);
    }

    public function proof(Request $request, PembayaranMembership $payment)
    {
        $request->validate(['bukti_pembayaran' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);

        return ApiResponse::success('Bukti pembayaran berhasil diunggah', new PaymentResource($this->service->uploadProof($payment, $request->file('bukti_pembayaran'))));
    }

    public function confirm(PembayaranMembership $payment)
    {
        return ApiResponse::success('Pembayaran berhasil dikonfirmasi', new PaymentResource($this->service->confirm($payment)));
    }

    public function cancel(PembayaranMembership $payment)
    {
        return ApiResponse::success('Pembayaran berhasil dibatalkan', new PaymentResource($this->service->cancel($payment)));
    }
}
