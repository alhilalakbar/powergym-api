<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CashierProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_produk' => $this->id_produk,
            'id_kategori_produk' => $this->id_kategori_produk,
            'kode_produk' => $this->kode_produk,
            'nama_produk' => $this->nama_produk,
            'harga' => $this->harga,
            'stok' => $this->stok,
            'stok_minimum' => $this->stok_minimum,
            'stok_maksimum' => $this->stok_maksimum,
            'status_produk' => $this->status_produk,
            'kategori' => $this->whenLoaded('kategori', fn (): array => [
                'id_kategori_produk' => $this->kategori->id_kategori_produk,
                'nama_kategori' => $this->kategori->nama_kategori,
            ]),
        ];
    }
}
