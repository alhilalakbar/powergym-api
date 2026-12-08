<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'metode_pembayaran' => ['required', 'in:qris,tunai'],
            'total_harga' => ['prohibited'],
            'diskon' => ['prohibited'],
            'details' => ['required', 'array', 'min:1'],
            'details.*.id_produk' => ['required', 'integer', 'exists:produk,id_produk'],
            'details.*.jumlah' => ['required', 'integer', 'min:1'],
            'details.*.harga_jual_satuan' => ['prohibited'],
            'details.*.subtotal' => ['prohibited'],
            'details.*.hpp_satuan' => ['prohibited'],
        ];
    }
}
