<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class PurchasingReportIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d'],
            'search' => ['sometimes', 'string', 'max:100'],
            'status_penerimaan' => ['sometimes', 'in:belum_diterima,diterima_sebagian,selesai_diterima'],
            'status_pembayaran' => ['sometimes', 'in:belum_lunas,lunas'],
            'status_pembelian' => ['sometimes', 'in:draft,dipesan,dibatalkan'],
            'id_supplier_produk' => ['sometimes', 'integer', 'exists:supplier_produk,id_supplier_produk'],
            'id_permintaan' => ['sometimes', 'integer', 'exists:permintaan_pembelian,id_permintaan'],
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
