<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StorePaketMembershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['kode_paket_membership' => ['prohibited'], 'nama_paket_membership' => ['required', 'string', 'max:100'], 'durasi' => ['required', 'integer', 'min:1'], 'harga' => ['required', 'numeric', 'min:0'], 'status_paket' => ['required', 'in:aktif,nonaktif']];
    }
}
