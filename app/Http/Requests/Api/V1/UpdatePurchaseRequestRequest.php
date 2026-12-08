<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePurchaseRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['alasan' => 'nullable|string', 'catatan' => 'nullable|string', 'details' => 'required|array|min:1', 'details.*.id_produk' => 'required|integer|distinct|exists:produk,id_produk', 'details.*.jumlah_diminta' => 'required|integer|min:1', 'details.*.catatan' => 'nullable|string'];
    }
}
