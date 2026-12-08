<?php

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $rawTimestamp = $this->getRawOriginal('waktu_pembayaran_berhasil');

        return ['id_pembayaran_membership' => $this->id_pembayaran_membership, 'id_membership' => $this->id_membership, 'id_pengguna' => $this->id_pengguna, 'kode_pembayaran_membership' => $this->kode_pembayaran_membership, 'tanggal_pembayaran' => $this->tanggal_pembayaran?->toISOString(), 'jumlah_pembayaran' => $this->jumlah_pembayaran, 'metode_pembayaran' => $this->metode_pembayaran, 'status_pembayaran' => $this->status_pembayaran, 'waktu_pembayaran_berhasil' => $rawTimestamp === null ? null : CarbonImmutable::createFromFormat('Y-m-d H:i:s', $rawTimestamp, 'Asia/Jakarta')->toISOString(true), 'bukti_pembayaran' => $this->bukti_pembayaran !== null, 'membership' => $this->whenLoaded('membership')];
    }
}
