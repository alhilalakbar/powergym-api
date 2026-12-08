<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOpeningStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'catatan' => 'nullable|string|max:500',
            'details' => 'required|array|min:1',
            'details.*.id_produk' => 'required|integer|distinct|exists:produk,id_produk',
            'details.*.jumlah' => 'required|integer|min:1',
            'details.*.harga_perolehan_satuan' => 'required|numeric|min:0',
        ];
    }
}
