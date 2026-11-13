<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MemberCheckinPreviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'eligible' => true,
            'card' => [
                'id_rfid_cards' => $this['card']->id_rfid_cards,
                'uuid_kartu' => $this['card']->uuid_kartu,
                'status_kartu' => $this['card']->status_kartu,
            ],
            'member' => [
                'id_member' => $this['member']->id_member,
                'kode_member' => $this['member']->kode_member,
                'nama_member' => $this['member']->nama_member,
                'status_member' => $this['member']->status_member,
            ],
            'membership' => [
                'id_membership' => $this['membership']->id_membership,
                'status_membership' => $this['membership']->status_membership,
                'tanggal_mulai' => $this['membership']->tanggal_mulai?->format('Y-m-d'),
                'tanggal_berakhir' => $this['membership']->tanggal_berakhir?->format('Y-m-d'),
            ],
            'last_checkin' => $this['last_checkin'] === null ? null : [
                'tanggal_checkin' => $this['last_checkin']->tanggal_checkin?->toISOString(),
            ],
        ];
    }
}
