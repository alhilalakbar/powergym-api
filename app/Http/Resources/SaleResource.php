<?php

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_penjualan' => $this->id_penjualan,
            'id_pengguna' => $this->id_pengguna,
            'kode_penjualan' => $this->kode_penjualan,
            'tanggal_penjualan' => $this->tanggal_penjualan?->toISOString(),
            'total_harga' => $this->total_harga,
            'metode_pembayaran' => $this->metode_pembayaran,
            'status_pembayaran' => $this->status_pembayaran,
            'waktu_pembayaran_berhasil' => $this->paymentTimestamp(),
            'bukti_pembayaran' => $this->bukti_pembayaran !== null,
            'pengguna' => $this->whenLoaded('pengguna'),
            'details' => DetailSaleResource::collection($this->whenLoaded('details')),
        ];
    }

    private function paymentTimestamp(): ?string
    {
        $raw = $this->getRawOriginal('waktu_pembayaran_berhasil');

        return $raw === null ? null : CarbonImmutable::createFromFormat('Y-m-d H:i:s', $raw, 'Asia/Jakarta')->toISOString(true);
    }
}
