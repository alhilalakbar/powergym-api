<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RfidMemberResolutionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_member' => $this->member->id_member,
            'kode_member' => $this->member->kode_member,
            'nama_member' => $this->member->nama_member,
            'tanggal_daftar' => $this->member->tanggal_daftar?->format('Y-m-d'),
            'status_member' => $this->member->status_member,
            'id_rfid_cards' => $this->id_rfid_cards,
            'uuid_kartu' => $this->uuid_kartu,
            'status_kartu' => $this->status_kartu,
        ];
    }
}
