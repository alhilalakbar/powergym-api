<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role?->nama_role === 'Admin';
    }

    public function rules(): array
    {
        return [
            'id_supplier_produk' => ['required', 'integer', 'exists:supplier_produk,id_supplier_produk'],
            'metode_pembayaran' => ['required', 'in:tunai,transfer'],
            'details' => ['required', 'array', 'min:1'],
            'details.*.id_produk' => ['required', 'integer', 'exists:produk,id_produk'],
            'details.*.jumlah' => ['required', 'integer', 'min:1'],
            'details.*.harga_beli_satuan' => ['required', 'numeric', 'min:0'],
        ];
    }
}
