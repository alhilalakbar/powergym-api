<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MemberCheckinResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_member_checkins' => $this->id_member_checkins,
            'kode_member_checkins' => $this->kode_member_checkins,
            'id_pengguna' => $this->id_pengguna,
            'id_member' => $this->id_member,
            'id_rfid_cards' => $this->id_rfid_cards,
            'tanggal_checkin' => $this->tanggal_checkin?->toISOString(),
            'member' => $this->whenLoaded('member'),
            'rfid_card' => $this->whenLoaded('rfidCard', fn () => new RfidCardResource($this->rfidCard)),
            'pengguna' => $this->whenLoaded('pengguna', fn () => new PenggunaResource($this->pengguna)),
        ];
    }
}
