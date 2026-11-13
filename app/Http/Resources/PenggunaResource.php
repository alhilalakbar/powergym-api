<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PenggunaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_pengguna' => $this->id_pengguna,
            'username' => $this->username,
            'nama_lengkap' => $this->nama_lengkap,
            'email' => $this->email,
            'wajib_ganti_password' => (bool) $this->wajib_ganti_password,
            'role' => $this->whenLoaded('role', fn () => [
                'id_role' => $this->role->id_role,
                'nama_role' => $this->role->nama_role,
            ]),
        ];
    }
}
