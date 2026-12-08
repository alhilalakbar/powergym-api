<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class DecidePurchaseRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['status' => 'required|in:disetujui,ditolak', 'catatan' => 'nullable|string', 'details' => 'required|array|min:1', 'details.*.id_detail_permintaan' => 'required|integer|distinct', 'details.*.jumlah_disetujui' => 'required|integer|min:0'];
    }
}
