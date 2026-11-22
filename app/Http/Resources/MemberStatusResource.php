<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MemberStatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_member' => $this->member->id_member,
            'kode_member' => $this->member->kode_member,
            'nama_member' => $this->member->nama_member,
            'status_member' => $this->member->status_member,
            'membership' => $this->membership === null ? null : [
                'id_membership' => $this->membership->id_membership,
                'nama_paket' => $this->membership->paket?->nama_paket_membership,
                'tanggal_mulai' => $this->membership->tanggal_mulai?->format('Y-m-d'),
                'tanggal_berakhir' => $this->membership->tanggal_berakhir?->format('Y-m-d'),
                'status_membership' => $this->membership->status_membership,
                'sisa_hari' => $this->remainingDays,
                'status_masa_berlaku' => $this->membershipStatus,
            ],
            'last_membership' => $this->lastMembership === null ? null : [
                'id_membership' => $this->lastMembership->id_membership,
                'nama_paket' => $this->lastMembership->paket?->nama_paket_membership,
                'tanggal_mulai' => $this->lastMembership->tanggal_mulai?->format('Y-m-d'),
                'tanggal_berakhir' => $this->lastMembership->tanggal_berakhir?->format('Y-m-d'),
                'status_membership' => $this->lastMembership->status_membership,
                'status_pembayaran' => $this->lastPayment?->status_pembayaran,
            ],
            'rfid' => [
                'terdaftar' => $this->card !== null,
                'status_kartu' => $this->card?->status_kartu,
            ],
        ];
    }
}
