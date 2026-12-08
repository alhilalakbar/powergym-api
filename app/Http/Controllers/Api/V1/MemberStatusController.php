<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\MemberStatusRequest;
use App\Http\Resources\MemberStatusResource;
use App\Models\Member;
use App\Models\RfidCard;
use App\Support\ApiResponse;
use Carbon\CarbonImmutable;

class MemberStatusController extends Controller
{
    public function show(MemberStatusRequest $request)
    {
        $member = match (true) {
            $request->filled('uuid_kartu') => RfidCard::with('member')->where('uuid_kartu', $request->string('uuid_kartu'))->firstOrFail()->member,
            $request->filled('kode_member') => Member::where('kode_member', $request->string('kode_member'))->firstOrFail(),
            default => Member::findOrFail($request->integer('id_member')),
        };

        $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();
        $membership = $member->memberships()
            ->with('paket')
            ->where('status_membership', 'aktif')
            ->whereDate('tanggal_mulai', '<=', $today)
            ->whereDate('tanggal_berakhir', '>=', $today)
            ->whereHas('pembayaran', fn ($query) => $query->where('status_pembayaran', 'berhasil'))
            ->orderByDesc('tanggal_berakhir')->orderByDesc('id_membership')->first();
        $lastMembership = $member->memberships()
            ->with('paket')
            ->latest('id_membership')
            ->first();
        $lastPayment = $lastMembership?->pembayaran()
            ->latest('id_pembayaran_membership')
            ->first();
        $card = $request->filled('uuid_kartu')
            ? RfidCard::where('uuid_kartu', $request->string('uuid_kartu'))->first()
            : $member->rfidCards()->where('status_kartu', 'aktif')->latest('id_rfid_cards')->first();

        $payload = new class($member, $membership, $lastMembership, $lastPayment, $card, $today)
        {
            public function __construct(public $member, public $membership, public $lastMembership, public $lastPayment, public $card, string $today)
            {
                $this->remainingDays = $membership === null ? null : CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($membership->tanggal_berakhir), false);
                $this->membershipStatus = $membership === null ? 'belum_berlangganan' : 'aktif';
            }

            public ?int $remainingDays;

            public string $membershipStatus;
        };

        return ApiResponse::success('Status member berhasil diambil', new MemberStatusResource($payload));
    }
}
