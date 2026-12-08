<?php

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VisitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_visit' => $this->id_visit,
            'id_pengguna' => $this->id_pengguna,
            'kode_visit' => $this->kode_visit,
            'tanggal_kunjungan' => $this->tanggal_kunjungan?->toISOString(),
            'biaya_masuk' => $this->biaya_masuk,
            'metode_pembayaran' => $this->metode_pembayaran,
            'status_pembayaran' => $this->status_pembayaran,
            'waktu_pembayaran_berhasil' => $this->paymentTimestamp(),
            'bukti_pembayaran' => $this->bukti_pembayaran !== null,
            'pengguna' => new PenggunaResource($this->whenLoaded('pengguna')),
        ];
    }

    private function paymentTimestamp(): ?string
    {
        $raw = $this->getRawOriginal('waktu_pembayaran_berhasil');

        return $raw === null ? null : CarbonImmutable::createFromFormat('Y-m-d H:i:s', $raw, 'Asia/Jakarta')->toISOString(true);
    }
}
