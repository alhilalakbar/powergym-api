<?php

namespace App\Http\Resources;

use App\Models\{PembelianStok, PenerimaanPembelian, PermintaanPembelian, StokAwal};
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InventoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        if ($this->resource instanceof PembelianStok) {
            $this->resource->loadMissing([
                'details.produk', 'details.receipts', 'supplier', 'request', 'receipts.details.purchaseDetail',
                'cancelledBy', 'paidBy',
            ]);

            return [
                'id_pembelian_stok' => $this->id_pembelian_stok,
                'id_permintaan' => $this->id_permintaan,
                'request' => $this->request ? [
                    'id_permintaan' => $this->request->id_permintaan,
                    'kode_permintaan' => $this->request->kode_permintaan,
                    'status_permintaan' => $this->request->status_permintaan,
                ] : null,
                'id_supplier_produk' => $this->id_supplier_produk,
                'supplier' => $this->supplier?->only(['id_supplier_produk', 'kode_supplier_produk', 'nama_supplier', 'nomor_telepon', 'alamat_supplier', 'status_supplier']),
                'id_pengguna' => $this->id_pengguna,
                'kode_pembelian' => $this->kode_pembelian,
                'tanggal_pembelian' => $this->tanggal_pembelian,
                'metode_pembayaran' => $this->metode_pembayaran,
                'status_pembayaran' => $this->status_pembayaran,
                'total_harga' => $this->total_harga,
                'bukti_pembayaran' => $this->bukti_pembayaran !== null,
                'bukti_nota' => $this->bukti_nota !== null,
                'tanggal_pelunasan' => $this->tanggal_pelunasan,
                'id_pelunas' => $this->id_pelunas,
                'pelunas' => $this->paidBy?->only(['id_pengguna', 'nama_lengkap', 'username']),
                'status_penerimaan' => $this->status_penerimaan,
                'status_pembelian' => $this->status_pembelian,
                'tanggal_pembatalan' => $this->tanggal_pembatalan,
                'id_pembatal' => $this->id_pembatal,
                'pembatal' => $this->cancelledBy?->only(['id_pengguna', 'nama_lengkap', 'username']),
                'alasan_pembatalan' => $this->alasan_pembatalan,
                'details' => $this->details->map(fn ($detail) => [
                    'id_detail_pembelian_stok' => $detail->id_detail_pembelian_stok,
                    'id_produk' => $detail->id_produk,
                    'produk' => $detail->produk?->only(['id_produk', 'id_kategori_produk', 'kode_produk', 'nama_produk', 'harga', 'stok', 'stok_minimum', 'status_produk']),
                    'jumlah' => $detail->jumlah,
                    'harga_beli_satuan' => $detail->harga_beli_satuan,
                    'subtotal' => $detail->subtotal,
                    'jumlah_diterima' => (int) $detail->receipts->sum('jumlah'),
                    'qty_tersisa' => (int) $detail->receipts->sum('qty_tersisa'),
                ])->values(),
                'receipts' => $this->receipts->map(fn ($receipt) => [
                    'id_penerimaan' => $receipt->id_penerimaan,
                    'kode_penerimaan' => $receipt->kode_penerimaan,
                    'id_penerima' => $receipt->id_penerima,
                    'tanggal_penerimaan' => $receipt->tanggal_penerimaan,
                    'catatan' => $receipt->catatan,
                    'details' => $receipt->details->map(fn ($detail) => [
                        'id_detail_penerimaan' => $detail->id_detail_penerimaan,
                        'id_detail_pembelian_stok' => $detail->id_detail_pembelian_stok,
                        'jumlah' => $detail->jumlah,
                        'qty_tersisa' => $detail->qty_tersisa,
                    ])->values(),
                ])->values(),
            ];
        }

        if ($this->resource instanceof StokAwal) {
            $this->resource->loadMissing(['details.produk', 'pengguna']);
            $details = $this->resource->details->map(fn ($d) => [
                'id_detail_stok_awal' => $d->id_detail_stok_awal,
                'id_produk' => $d->id_produk,
                'produk' => $d->produk?->only(['id_produk', 'id_kategori_produk', 'kode_produk', 'nama_produk', 'harga', 'stok', 'stok_minimum', 'status_produk']),
                'jumlah' => $d->jumlah,
                'harga_perolehan_satuan' => $d->harga_perolehan_satuan,
                'subtotal' => $d->subtotal,
                'qty_tersisa' => $d->qty_tersisa,
            ])->values();
            return ['id_stok_awal'=>$this->id_stok_awal,'kode_stok_awal'=>$this->kode_stok_awal,'id_pengguna'=>$this->id_pengguna,'pengguna'=>$this->pengguna?->only(['id_pengguna','nama_lengkap','username']),'tanggal_pencatatan'=>$this->tanggal_pencatatan,'catatan'=>$this->catatan,'status_stok_awal'=>$this->status_stok_awal,'total_nilai'=>$details->sum(fn($d)=>(float)$d['subtotal']),'details'=>$details->all()];
        }

        if ($this->resource instanceof PenerimaanPembelian) {
            $this->resource->loadMissing(['purchase.supplier', 'details.purchaseDetail.produk']);
            return [
                'id_penerimaan' => $this->id_penerimaan,
                'kode_penerimaan' => $this->kode_penerimaan,
                'id_pembelian_stok' => $this->id_pembelian_stok,
                'purchase' => $this->purchase ? [
                    'id_pembelian_stok' => $this->purchase->id_pembelian_stok,
                    'kode_pembelian' => $this->purchase->kode_pembelian,
                    'supplier' => $this->purchase->supplier?->only(['id_supplier_produk', 'kode_supplier_produk', 'nama_supplier']),
                ] : null,
                 'id_penerima' => $this->id_penerima,
                 'penerima' => $this->penerima ? ['id_pengguna' => $this->penerima->id_pengguna, 'nama_penerima' => $this->penerima->nama_lengkap] : null,
                'tanggal_penerimaan' => $this->tanggal_penerimaan,
                'catatan' => $this->catatan,
                'details' => $this->details->map(fn ($detail) => [
                    'id_detail_penerimaan' => $detail->id_detail_penerimaan,
                    'id_detail_pembelian_stok' => $detail->id_detail_pembelian_stok,
                    'produk' => $detail->purchaseDetail?->produk?->only(['id_produk', 'kode_produk', 'nama_produk']),
                    'jumlah' => $detail->jumlah,
                    'qty_tersisa' => $detail->qty_tersisa,
                ])->values(),
            ];
        }

         if ($this->resource instanceof PermintaanPembelian) {
            $this->resource->loadMissing(['details.produk','pengaju','penyetuju']);
             return ['id_permintaan'=>$this->id_permintaan,'kode_permintaan'=>$this->kode_permintaan,'id_pengaju'=>$this->id_pengaju,'pengaju'=>$this->pengaju?->only(['id_pengguna','nama_lengkap','username']),'id_penyetuju'=>$this->id_penyetuju,'penyetuju'=>$this->penyetuju?->only(['id_pengguna','nama_lengkap','username']),'tanggal_permintaan'=>$this->tanggal_permintaan,'tanggal_persetujuan'=>$this->tanggal_persetujuan,'status_permintaan'=>$this->status_permintaan,'alasan'=>$this->alasan,'catatan'=>$this->catatan,'catatan_persetujuan'=>$this->catatan_persetujuan,'details'=>$this->details->map(fn($d)=>['id_detail_permintaan'=>$d->id_detail_permintaan,'id_permintaan'=>$d->id_permintaan,'id_produk'=>$d->id_produk,'produk'=>$d->produk?->only(['id_produk','id_kategori_produk','kode_produk','nama_produk','harga','stok','stok_minimum','status_produk']),'jumlah_diminta'=>$d->jumlah_diminta,'jumlah_disetujui'=>$d->jumlah_disetujui,'jumlah_sudah_dipesan'=>(int)($d->jumlah_sudah_dipesan ?? 0),'jumlah_tersisa'=>(int)($d->jumlah_tersisa ?? max(0,(int)($d->jumlah_disetujui ?? 0))),'catatan'=>$d->catatan])->values()->all()];
        }

        return $this->resource->toArray();
    }
}
