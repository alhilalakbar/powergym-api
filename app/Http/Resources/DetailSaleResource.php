<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DetailSaleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_detail_penjualan' => $this->id_detail_penjualan,
            'id_penjualan' => $this->id_penjualan,
            'id_produk' => $this->id_produk,
            'jumlah' => $this->jumlah,
            'harga_jual_satuan' => $this->harga_jual_satuan,
            'hpp_satuan' => $this->hpp_satuan,
            'hpp_complete' => $this->hpp_satuan !== null,
            'hpp_status' => $this->hpp_satuan !== null ? 'lengkap' : 'tidak_lengkap',
            'subtotal' => $this->subtotal,
            'produk' => new InventoryResource($this->whenLoaded('produk')),
        ];
    }
}
