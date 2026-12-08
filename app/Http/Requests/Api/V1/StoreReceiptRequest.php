<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['catatan' => 'nullable|string', 'details' => 'required|array|min:1', 'details.*.id_detail_pembelian_stok' => 'required|integer', 'details.*.jumlah' => 'required|integer|min:1'];
    }
}
