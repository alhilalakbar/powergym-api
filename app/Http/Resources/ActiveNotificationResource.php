<?php

namespace App\Http\Resources;

use App\Models\PermintaanPembelian;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActiveNotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var PermintaanPembelian $requestModel */
        $requestModel = $this->resource;
        $status = (string) $requestModel->status_permintaan;
        $isPending = $status === 'pending';
        $statusKey = $isPending ? 'pending' : ($status === 'disetujui' ? 'approved' : 'rejected');
        $code = (string) $requestModel->kode_permintaan;

        return [
            'event_key' => "purchase-request:{$requestModel->id_permintaan}:{$statusKey}",
            'type' => $isPending
                ? 'purchase_request_pending'
                : "purchase_request_{$statusKey}",
            'title' => $isPending
                ? 'Permintaan pembelian baru'
                : ($status === 'disetujui' ? 'Permintaan pembelian disetujui' : 'Permintaan pembelian ditolak'),
            'message' => $isPending
                ? "Permintaan {$code} menunggu persetujuan Owner."
                : ($status === 'disetujui'
                    ? "Permintaan {$code} telah disetujui Owner."
                    : "Permintaan {$code} telah ditolak Owner."),
            'entity_type' => 'permintaan_pembelian',
            'entity_id' => (int) $requestModel->id_permintaan,
            'entity_code' => $code,
            'status' => $status,
            'created_at' => ($isPending ? $requestModel->tanggal_permintaan : $requestModel->tanggal_persetujuan)
                ?->copy()->timezone('Asia/Jakarta')->toIso8601String(),
        ];
    }
}
