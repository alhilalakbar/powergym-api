<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RfidCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_rfid_cards' => $this->id_rfid_cards,
            'id_member' => $this->id_member,
            'uuid_kartu' => $this->uuid_kartu,
            'tanggal_terbit' => $this->tanggal_terbit?->toISOString(),
            'status_kartu' => $this->status_kartu,
            'tanggal_dinonaktifkan' => $this->tanggal_dinonaktifkan?->toISOString(),
            'alasan_nonaktif' => $this->alasan_nonaktif,
            'member' => $this->whenLoaded('member'),
        ];
    }
}
