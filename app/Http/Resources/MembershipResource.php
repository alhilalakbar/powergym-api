<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MembershipResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id_membership' => $this->id_membership, 'id_member' => $this->id_member, 'id_paket_membership' => $this->id_paket_membership, 'harga_paket_snapshot' => $this->harga_paket_snapshot, 'durasi_paket_snapshot' => $this->durasi_paket_snapshot, 'tanggal_mulai' => $this->tanggal_mulai?->format('Y-m-d'), 'tanggal_berakhir' => $this->tanggal_berakhir?->format('Y-m-d'), 'status_membership' => $this->status_membership, 'member' => $this->whenLoaded('member'), 'paket' => $this->whenLoaded('paket'), 'pembayaran' => $this->whenLoaded('pembayaran')];
    }
}
