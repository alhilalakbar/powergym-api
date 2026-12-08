<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreMembershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['id_member' => ['required', 'integer', 'exists:members,id_member'], 'id_paket_membership' => ['required', 'integer', 'exists:paket_membership,id_paket_membership'], 'harga_paket_snapshot' => ['prohibited'], 'durasi_paket_snapshot' => ['prohibited'], 'harga' => ['prohibited'], 'durasi' => ['prohibited'], 'tanggal_mulai' => ['prohibited'], 'tanggal_berakhir' => ['prohibited'], 'status_membership' => ['prohibited']];
    }
}
