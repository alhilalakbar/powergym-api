<?php

namespace App\Http\Resources;

use App\Models\PembelianStok;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class PurchasingReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing(['details.produk', 'supplier', 'request']);
        $detail = fn ($row): array => [
            'id_detail_pembelian_stok' => $row->id_detail_pembelian_stok,
            'id_produk' => $row->id_produk,
            'produk' => $row->produk?->only(['id_produk', 'kode_produk', 'nama_produk']),
            'jumlah' => $row->jumlah,
            'harga_beli_satuan' => $row->harga_beli_satuan,
            'subtotal' => $row->subtotal,
            'jumlah_diterima' => $row->relationLoaded('receipts') ? (int) $row->receipts->sum('jumlah') : null,
            'qty_tersisa' => $row->relationLoaded('receipts') ? (int) $row->receipts->sum('qty_tersisa') : null,
        ];

        $data = [
            'id_pembelian_stok' => $this->id_pembelian_stok,
            'id_permintaan' => $this->id_permintaan,
            'request' => $this->request ? [
                'id_permintaan' => $this->request->id_permintaan,
                'kode_permintaan' => $this->request->kode_permintaan,
                'status_permintaan' => $this->request->status_permintaan,
            ] : null,
            'supplier' => $this->supplier?->only(['id_supplier_produk', 'kode_supplier_produk', 'nama_supplier']),
            'kode_pembelian' => $this->kode_pembelian,
            'tanggal_pembelian' => $this->tanggal_pembelian,
            'metode_pembayaran' => $this->metode_pembayaran,
            'status_pembayaran' => $this->status_pembayaran,
            'total_harga' => $this->total_harga,
            'status_penerimaan' => $this->status_penerimaan,
            'status_pembelian' => $this->status_pembelian,
            'bukti_pembayaran' => $this->documentAvailable($this->bukti_pembayaran, 'bukti_pembayaran'),
            'bukti_nota' => $this->documentAvailable($this->bukti_nota, 'bukti_nota'),
            'details' => $this->details->map($detail)->values(),
        ];

        if ($this->resource instanceof PembelianStok && $this->relationLoaded('receipts')) {
            $data['receipts'] = $this->receipts->map(fn ($receipt) => [
                'id_penerimaan' => $receipt->id_penerimaan,
                'kode_penerimaan' => $receipt->kode_penerimaan,
                'id_penerima' => $receipt->id_penerima,
                'tanggal_penerimaan' => $receipt->tanggal_penerimaan,
                'catatan' => $receipt->catatan,
                'details' => $receipt->details->map(fn ($row) => [
                    'id_detail_penerimaan' => $row->id_detail_penerimaan,
                    'id_detail_pembelian_stok' => $row->id_detail_pembelian_stok,
                    'jumlah' => $row->jumlah,
                    'qty_tersisa' => $row->qty_tersisa,
                ])->values(),
            ])->values();
        }

        return $data;
    }

    private function documentAvailable(?string $path, string $type): bool
    {
        if ($path === null || ! str_starts_with($path, $type.'/')) {
            return false;
        }
        try {
            return Storage::disk('purchase_documents')->exists($path);
        } catch (\Throwable) {
            return false;
        }
    }
}
