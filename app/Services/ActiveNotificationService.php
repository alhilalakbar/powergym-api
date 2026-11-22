<?php

namespace App\Services;

use App\Models\Pengguna;
use App\Models\PermintaanPembelian;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ActiveNotificationService
{
    public function activeFor(Pengguna $user, int $perPage = 20): LengthAwarePaginator
    {
        $query = PermintaanPembelian::query();

        if ($user->role?->nama_role === 'Owner') {
            $query
                ->where('status_permintaan', 'pending')
                ->orderByDesc('tanggal_permintaan')
                ->orderByDesc('id_permintaan');
        } else {
            $query
                ->where('id_pengaju', $user->id_pengguna)
                ->whereIn('status_permintaan', ['disetujui', 'ditolak'])
                ->orderByDesc('tanggal_persetujuan')
                ->orderByDesc('id_permintaan');
        }

        return $query->paginate($perPage)->withQueryString();
    }
}
