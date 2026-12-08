<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReceiptReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'in:10,20,50,100'],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d'],
            'search' => ['sometimes', 'string', 'max:100'],
            'id_pembelian_stok' => ['sometimes', 'integer', 'exists:pembelian_stok,id_pembelian_stok'],
            'id_supplier_produk' => ['sometimes', 'integer', 'exists:supplier_produk,id_supplier_produk'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->filled('date_from') && $this->filled('date_to') && $this->input('date_from') > $this->input('date_to')) {
                $validator->errors()->add('date_from', 'date_from tidak boleh melebihi date_to.');
            }
        });
    }
}
