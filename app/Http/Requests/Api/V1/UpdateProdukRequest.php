<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProdukRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['id_kategori_produk' => 'sometimes|exists:kategori_produk,id_kategori_produk', 'kode_produk' => 'prohibited', 'nama_produk' => 'sometimes|string|max:150', 'harga' => 'sometimes|numeric|min:0', 'stok' => 'prohibited', 'stok_minimum' => 'sometimes|integer|min:0', 'stok_maksimum' => 'sometimes|integer|min:1', 'status_produk' => 'sometimes|in:aktif,nonaktif'];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if (! $this->hasAny(['stok_minimum', 'stok_maksimum'])) {
                return;
            }

            $minimum = $this->has('stok_minimum')
                ? (int) $this->input('stok_minimum')
                : (int) $this->route('produk')->stok_minimum;
            $maximum = $this->has('stok_maksimum')
                ? (int) $this->input('stok_maksimum')
                : (int) $this->route('produk')->stok_maksimum;

            if ($maximum < $minimum) {
                $validator->errors()->add('stok_maksimum', 'Stok maksimum tidak boleh lebih kecil dari stok minimum.');
            }
        });
    }
}
