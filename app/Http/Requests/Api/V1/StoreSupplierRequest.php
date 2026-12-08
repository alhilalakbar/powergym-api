<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['kode_supplier_produk' => 'prohibited', 'nama_supplier' => 'required|string|max:150', 'nomor_telepon' => 'nullable|string|max:30', 'alamat_supplier' => 'nullable|string', 'status_supplier' => 'required|in:aktif,nonaktif'];
    }
}
