<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreKategoriProdukRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['nama_kategori' => ['required', 'string', 'max:100', 'unique:kategori_produk,nama_kategori'], 'status_kategori' => ['sometimes', 'in:aktif,nonaktif']];
    }
}
